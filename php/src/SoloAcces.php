<?php
/**
 * Sijil Solo, étape 2 : confirmation de l'adresse e-mail par un lien. Le solo n'est jamais ouvert par simple saisie de l'adresse : un lien à usage unique (15 minutes)
 * est envoyé à l'adresse, et seule la personne qui lit cette boîte peut le suivre. Fermé tant que config.php n'a pas `solo_actif => true` (l'espace solo arrive à l'étape 3).
 *  - demander($email) : réponse TOUJOURS identique (« envoyé »), que l'adresse soit libre ou non ; le lien n'est envoyé que si l'adresse n'appartient à aucune entreprise ;
 *    limites : 3 par heure et par adresse, 10 par heure et par adresse IP, 200 par heure au total.
 *  - verifier($token) : consomme le lien (usage unique), revérifie que l'adresse est toujours libre, ouvre (ou crée) le compte solo et sa session : { email, token, user }.
 */
final class SoloAcces {
    const TTL = 900;
    private static ?bool $memo = null;
    /** Ouvert si config.php dit `solo_actif => true`, OU si l'éditeur l'a ouvert dans sa console (Vitrine → Abonnés → Sijil Solo). Fermé par défaut. */
    public static function actif(): bool {
        if (conf('solo_actif', false)) return true;
        if (self::$memo === null) { try { self::$memo = Store::withPrefixe('', fn() => Props::get('SOLO_ACTIF')) === '1'; } catch (Throwable $e) { return false; } }
        return self::$memo;
    }
    public static function oublier(): void { self::$memo = null; }
    private static function cle(string $token): string { return 'SLT_' . hash('sha256', $token); }
    public static function demander($email): array {
        if (!self::actif()) throw httpErr("Sijil Solo n'est pas encore ouvert");
        $email = mb_strtolower(trim((string)$email));
        if (!Format::validEmail($email) || mb_strlen($email) > 120) throw httpErr('Adresse e-mail invalide');
        if ($email === SoloEspace::DEMO_EMAIL) throw httpErr('Adresse e-mail invalide');
        $ip = md5((string)($_SERVER['REMOTE_ADDR'] ?? 'local'));
        if (!Format::allow('SL_IP_' . $ip, 10, 3600) || !Format::allow('SL_ALL', 200, 3600)) throw httpErr('Trop de demandes en ce moment, réessayez plus tard');
        if (!Format::allow('SL_' . hash('sha256', $email), 3, 3600)) throw httpErr('Trop de demandes pour cette adresse, réessayez dans une heure');
        $t0 = microtime(true);
        if (EmailEspaces::calculer($email)['etat'] === 'solo') {
            $token = bin2hex(random_bytes(24));
            Cache::put(self::cle($token), json_encode(['e' => $email]), self::TTL);
            $lien = rtrim(Mail::shell(), '/') . '/?solo=' . $token;
            try {
                Mail::send(['to' => $email, 'subject' => 'Sijil Solo — confirmez votre adresse / Confirm your address / أكّد بريدك', 'cta' => ['label' => 'Confirmer mon adresse', 'url' => $lien],
                    'body' => "Bonjour,\n\nPour ouvrir votre espace Sijil Solo (gratuit), confirmez votre adresse e-mail avec ce lien (valable 15 minutes, à usage unique) :\n$lien\n\nSi vous n'êtes pas à l'origine de cette demande, ignorez ce message : rien ne sera créé.\n\n---\nHello,\n\nTo open your free Sijil Solo space, confirm your e-mail address with this link (valid for 15 minutes, single use):\n$lien\n\nIf you did not ask for this, ignore this message: nothing will be created.\n\n---\nمرحبًا،\n\nلفتح مساحتك المجانية في Sijil Solo، أكّد بريدك الإلكتروني عبر هذا الرابط (صالح 15 دقيقة، لمرة واحدة):\n$lien\n\nإذا لم تطلب ذلك فتجاهل هذه الرسالة."]);
            } catch (Throwable $e) { error_log('Lien Solo non envoyé : ' . $e->getMessage()); }
        }
        $reste = 0.25 - (microtime(true) - $t0); if ($reste > 0) usleep((int)($reste * 1e6)); // même durée, adresse libre ou non
        return ['envoye' => true];
    }
    /** Adresse confirmée par le lien. Le lien ne sert qu'une fois, même si la vérification échoue. */
    public static function verifier($token): array {
        if (!self::actif()) throw httpErr("Sijil Solo n'est pas encore ouvert");
        $token = (string)$token;
        if (!Format::allow('SLV_' . md5((string)($_SERVER['REMOTE_ADDR'] ?? 'local')), 20, 3600)) throw httpErr('Trop de tentatives, réessayez plus tard');
        if (!preg_match('/^[a-f0-9]{48}$/', $token)) throw httpErr('Lien invalide ou expiré', 'LIEN');
        $v = Cache::get(self::cle($token)); Cache::remove(self::cle($token));
        $j = $v ? json_decode($v, true) : null;
        if (!is_array($j) || empty($j['e'])) throw httpErr('Lien invalide ou expiré', 'LIEN');
        if (EmailEspaces::calculer($j['e'])['etat'] !== 'solo') throw httpErr('Cette adresse est maintenant enregistrée dans une entreprise : connectez-vous chez elle', 'LIEN');
        return ['email' => $j['e']] + SoloEspace::ouvrirSession($j['e']);
    }
    /** Démonstration Sijil Solo : lien `?solo=demo` (non affiché sur la page publique : il est envoyé après inscription sur la vitrine). Limité par adresse IP. */
    public static function demo(): array {
        if (!self::actif()) throw httpErr("Sijil Solo n'est pas encore ouvert");
        if (!Format::allow('SLD_' . md5((string)($_SERVER['REMOTE_ADDR'] ?? 'local')), 30, 3600)) throw httpErr('Trop de demandes, réessayez plus tard');
        return SoloEspace::ouvrirDemo();
    }
    // ----- ouverture par l'éditeur : contrôles préalables, interrupteur, chiffres -----
    private static function etat(string $etat, string $id, string $texte): array { return ['id' => $id, 'etat' => $etat, 'texte' => $texte]; }
    /** Ce qu'il faut avoir vérifié avant d'ouvrir : ko = bloquant, alerte = à surveiller, ok. */
    public static function controles(): array {
        $c = [];
        $m = Mail::reglages(); $smtp = !empty($m['smtp']['host']);
        $c[] = $smtp ? self::etat('ok', 'messagerie', 'Messagerie réglée (' . $m['smtp']['host'] . ') : les liens de confirmation et les codes pourront partir. Envoyez-vous un e-mail d\'essai (carte Messagerie) avant d\'ouvrir.')
            : self::etat('ko', 'messagerie', 'Aucun serveur de messagerie réglé : sans lui, aucun lien de confirmation ne partirait (carte Messagerie ci-dessus).');
        $u = Mail::shell(); $c[] = preg_match('#^https://sijil\.jawladev\.com/$#', $u) ? self::etat('ok', 'adresse', 'Adresse publique : ' . $u) : self::etat('alerte', 'adresse', 'Adresse publique (app_url) : ' . $u . ' — les liens envoyés devraient pointer vers https://sijil.jawladev.com/');
        $cron = Store::withPrefixe('', fn() => Props::get('CRON_LAST')); $age = $cron === null ? null : time() - (int)$cron;
        $c[] = $age !== null && $age < 36 * 3600 ? self::etat('ok', 'cron', 'Tâche planifiée active (dernier passage il y a ' . max(1, (int)round($age / 60)) . ' min) : comptes dormants et sauvegarde SOLO.')
            : self::etat('alerte', 'cron', 'La tâche planifiée (cron.php) n\'a pas tourné depuis plus de 36 h : les comptes dormants ne seraient pas nettoyés et la sauvegarde SOLO dépendrait de la console JawlaDev.');
        $d = rtrim((string)conf('data_dir', SIJIL_ROOT . '/data'), '/');
        $c[] = is_dir($d) && is_writable($d) ? self::etat('ok', 'donnees', 'Dossier de données accessible en écriture.') : self::etat('ko', 'donnees', 'Dossier de données absent ou fermé en écriture : les sauvegardes échoueraient.');
        $cle = strlen((string)conf('backup_key', '') ?: (string)getenv('SIJIL_BACKUP_KEY')) >= 32 || is_file($d . '/sauvegardes/.cle');
        $c[] = $cle ? self::etat('ok', 'cle', 'Clé de chiffrement des sauvegardes en place.') : self::etat('alerte', 'cle', 'Aucune clé de chiffrement encore générée : elle le sera à la première sauvegarde (conservez-la : sans elle, une sauvegarde ne se relit pas).');
        try { SoloEspace::schema(); $c[] = self::etat('ok', 'tables', 'Tables Sijil Solo prêtes.'); } catch (Throwable $e) { $c[] = self::etat('ko', 'tables', 'Création des tables impossible : ' . $e->getMessage()); }
        return $c;
    }
    public static function reglage(array $u): array {
        Tenants::requireOwner($u); $dedans = (bool)conf('solo_actif', false);
        $r = ['ouvert' => self::actif(), 'par_config' => $dedans, 'controles' => self::controles(), 'demo' => rtrim(Mail::shell(), '/') . '/?solo=demo', 'google_client_id' => SoloGoogle::clientId()];
        if ($r['ouvert']) $r['chiffres'] = SoloEspace::compteurs();
        return $r;
    }
    /** Ouvre ou ferme Sijil Solo. Fermer ne supprime rien : les sessions solo s'arrêtent, les comptes et leurs données restent. Ouvrir est refusé si un contrôle bloquant échoue. */
    public static function definir(array $u, $ouvert): array {
        Tenants::requireOwner($u); $ouvert = $ouvert === true || $ouvert === '1' || $ouvert === 1;
        if (conf('solo_actif', false) && !$ouvert) throw httpErr("Sijil Solo est ouvert par config.php (solo_actif) : retirez ce réglage du serveur pour pouvoir le fermer ici");
        if ($ouvert) { foreach (self::controles() as $c) if ($c['etat'] === 'ko') throw httpErr('Ouverture refusée : ' . $c['texte']); }
        Store::withPrefixe('', fn() => $ouvert ? Props::set('SOLO_ACTIF', '1') : Props::delete('SOLO_ACTIF')); self::oublier();
        try { Store::withPrefixe('', fn() => Props::set('SOLO_JOURNAL', substr(gmdate('Y-m-d H:i') . ' ' . ($ouvert ? 'ouvert' : 'fermé') . ' par ' . ($u['email'] ?? '') . "\n" . (string)Props::get('SOLO_JOURNAL'), 0, 2000))); } catch (Throwable $e) { /* journal facultatif */ }
        return self::reglage($u);
    }
}

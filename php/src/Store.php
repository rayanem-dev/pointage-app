<?php
/** Accès à la base MySQL : une table par « onglet » de la version Apps Script (lecture/écriture groupées, mêmes noms et colonnes). */
final class Store {
    private static ?PDO $pdo = null;
    private static array $memo = [];
    /** Préfixe des tables de la société courante (« c_acme_ ») ; vide = tables de l'espace principal (installation historique). */
    private static string $prefix = '';
    /** Tables communes à toutes les sociétés (annuaire des clients, demandes d'essai). */
    const GLOBALES = ['clients', 'prospects', 'cache'];
    public static function prefix(): string { return self::$prefix; }
    public static function setPrefix(string $p): void { if (!preg_match('/^(c_[a-z0-9_-]{2,20}_)?$/', $p)) throw new InvalidArgumentException('Préfixe invalide'); if ($p !== self::$prefix) { self::$prefix = $p; self::$memo = []; } }
    /** Nom SQL (entre apostrophes inverses) d'une table, avec le préfixe de la société courante. */
    public static function t(string $name): string {
        $n = strtolower($name);
        return '`' . (in_array($n, self::GLOBALES, true) ? '' : self::$prefix) . $n . '`';
    }

    public static function pdo(): PDO {
        if (!self::$pdo) {
            $c = conf('db');
            $dsn = 'mysql:host=' . ($c['host'] ?? 'localhost') . ';' . (isset($c['port']) ? 'port=' . $c['port'] . ';' : '') . 'dbname=' . $c['name'] . ';charset=utf8mb4';
            self::$pdo = new PDO($dsn, $c['user'], $c['pass'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_EMULATE_PREPARES => false]);
            self::$pdo->exec("SET time_zone = '+00:00'");
        }
        return self::$pdo;
    }
    public static function reset(): void { self::$memo = []; }
    /** Exécute fn avec un autre préfixe de tables, puis revient à l'ancien. */
    public static function withPrefixe(string $p, callable $fn) { $old = self::$prefix; self::setPrefix($p); try { return $fn(); } finally { self::setPrefix($old); } }
    private static function table(string $name): string {
        if (!isset(CFG()['TABLES'][$name])) throw new InvalidArgumentException("Table inconnue : $name");
        return self::t($name);
    }
    /** Lignes de la table sous forme de tableaux associatifs de chaînes (comme Store.readTable). */
    public static function readTable(string $name): array {
        if (isset(self::$memo[$name])) return self::$memo[$name];
        $cols = CFG()['TABLES'][$name];
        $sql = 'SELECT `' . implode('`,`', $cols) . '` FROM ' . self::table($name) . ' ORDER BY seq';
        try { $rows = self::pdo()->query($sql)->fetchAll(); }
        catch (PDOException $e) {
            if ($e->getCode() === '42S02') Setup::createTables(); // table absente (installation antérieure à une nouvelle table) : création sans toucher aux données
            elseif ($e->getCode() === '42S22') Setup::ajouterColonnes(); // colonne ajoutée dans une version récente : ajoutée à la table existante, données conservées
            else throw $e;
            $rows = self::pdo()->query($sql)->fetchAll();
        }
        $out = [];
        foreach ($rows as $r) { $o = []; foreach ($cols as $c) $o[$c] = (string)($r[$c] ?? ''); $out[] = $o; }
        return self::$memo[$name] = $out;
    }
    /** Remplace le contenu de la table (comme Store.writeTable) ; sans effet si rien n'a changé. */
    public static function writeTable(string $name, array $objs): void {
        $cols = CFG()['TABLES'][$name];
        $new = [];
        foreach ($objs as $o) { $r = []; foreach ($cols as $c) $r[] = isset($o[$c]) ? (string)$o[$c] : ''; $new[] = $r; }
        $cur = array_map('array_values', self::readTable($name));
        if ($cur === $new) return;
        $pdo = self::pdo(); $own = !$pdo->inTransaction();
        if ($own) $pdo->beginTransaction();
        try {
            // Lignes inchangées en tête de table conservées ; le reste est réécrit.
            $same = 0; $n = min(count($cur), count($new));
            while ($same < $n && $cur[$same] === $new[$same]) $same++;
            if ($same === 0) $pdo->exec('DELETE FROM ' . self::table($name));
            else $pdo->exec('DELETE FROM ' . self::table($name) . ' WHERE seq > (SELECT m FROM (SELECT seq AS m FROM ' . self::table($name) . ' ORDER BY seq LIMIT 1 OFFSET ' . ($same - 1) . ') t)');
            $ins = array_slice($new, $same);
            if ($ins) {
                $ph = '(' . implode(',', array_fill(0, count($cols), '?')) . ')';
                foreach (array_chunk($ins, 200) as $chunk) {
                    $st = $pdo->prepare('INSERT INTO ' . self::table($name) . ' (`' . implode('`,`', $cols) . '`) VALUES ' . implode(',', array_fill(0, count($chunk), $ph)));
                    $st->execute(array_merge(...$chunk));
                }
            }
            if ($own && $pdo->inTransaction()) $pdo->commit();
        } catch (Throwable $e) { if ($own && $pdo->inTransaction()) $pdo->rollBack(); self::$memo = []; throw $e; }
        self::$memo[$name] = array_map(function ($r) use ($cols) { return array_combine($cols, $r); }, $new);
    }
    /** Verrou global pour toute écriture (transaction + verrou nommé : une seule écriture à la fois). */
    public static function withLock(callable $fn) {
        $pdo = self::pdo();
        if ($pdo->inTransaction()) return $fn();
        $ok = $pdo->query("SELECT GET_LOCK('sijil_write', 25)")->fetchColumn();
        if (!$ok) throw httpErr("Le serveur est occupé, réessayez dans un instant");
        $pdo->beginTransaction();
        try { $r = $fn(); if ($pdo->inTransaction()) $pdo->commit(); return $r; } // la création / suppression de tables (DDL) valide d'elle-même la transaction en cours
        catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); self::$memo = []; throw $e; }
        finally { $pdo->query("DO RELEASE_LOCK('sijil_write')"); }
    }
}

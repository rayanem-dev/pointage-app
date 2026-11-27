# -*- coding: utf-8 -*-
"""Textes des e-mails (premier contact, version direction, relance) en français, anglais et arabe."""
TEAL, BLUE = '#2FB5B4', '#16598D'
def DATA(lang, typ, X):
    p, b = X['p'], X['b']; APP, DEMO, FORM, MANUEL, SIGN = X['APP'], X['DEMO'], X['FORM'], X['MANUEL'], X['SIGN']
    D = {}
    # ---------------------------------------------------------------- FRANÇAIS
    D[('fr', 'premier-contact')] = dict(
        title='Sijil — la gestion du personnel mis à disposition, de A à Z', pre='Du bordereau des prix à la facture : un seul outil. Essayez-le tout de suite.',
        hero_t='Du bordereau des prix à la facture, sans ressaisie', hero_s='Sijil gère le temps de travail et les rotations, ainsi que la mise à disposition du personnel et du matériel de prestation de services, de A à Z.',
        intro=p('Bonjour,') + p('Vous mettez du personnel à disposition de vos clients ? Entre les fichiers Excel, les jours oubliés, les calculs à la main et les relances, ' + b('chaque fin de mois coûte du temps et expose à l’erreur') + '.') + p(b('Sijil') + ' relie tout, du bordereau des prix du contrat jusqu’à l’attachement et à la facture, avec les rotations (28/28, 14/14, 6/2…), les demandes et les documents du personnel.') + p('Vous pouvez l’essayer tout de suite, sans compte : identifiant <b>demo</b>, mot de passe <b>demo</b> (une entreprise fictive complète, tout peut être testé).'),
        blocks=[('exports.jpg', 'L’attachement et la facture en quelques clics', 'Les quantités viennent des jours pointés. Vous validez : le mois est figé. Fiche de pointage, attachement et facture s’exportent en Excel et en PDF, avec votre logo.'),
                ('client.jpg', 'Un compte client, en lecture seule', 'Votre client suit le pointage de son contrat, consulte les attachements validés et vous écrit une remarque directement sur le jour concerné.', True),
                ('materiel.jpg', 'Le matériel pointé comme le personnel', 'Camions, rétrochargeurs, véhicules 4x4 : chaque engin a sa ligne dans la grille et ses jours dans l’attachement, avec le prix unitaire du contrat.', True),
                ('jauge.jpg', 'Chaque demande, en un coup d’œil', 'Une jauge montre où en est la demande (reçue, direction, réponse, clôturée) ; le responsable dispose d’un tableau de bord pour tout suivre.')],
        box='<b style="font-size:18px">Essai gratuit, sans engagement</b><br><span style="color:#BFEDEC">Une démonstration en un clic, ou une entreprise d’essai à votre nom.</span>',
        ctas=[('Essayer la démo (demo / demo)', DEMO), ('Demander mon essai gratuit', FORM, BLUE), ('Ouvrir le manuel d’utilisation', MANUEL, BLUE)],
        sign=p('Je vous propose une démonstration de 20 minutes, sur votre propre cas. Répondez simplement à ce message ou écrivez-nous : <a href="mailto:' + X['MAIL'] + '">' + X['MAIL'] + '</a>.') + SIGN)
    D[('fr', 'direction')] = dict(
        title='Sijil — présentation pour la direction', pre='Pointage, demandes, documents, attachement et facture : ce que Sijil apporte à la direction et aux RH.',
        hero_t='Une vue claire du personnel et du contrat', hero_s='Pointage, demandes, documents, attachement et facture, au même endroit, pour la direction comme pour le terrain.',
        intro=p('Bonjour,') + p('Nous avons le plaisir de vous présenter ' + b('Sijil') + ', l’outil qui remplace les fichiers et les messages éparpillés. Il gère le pointage du personnel et du matériel, puis l’attachement et la facture du contrat qui en découlent.') + p('Pour la direction : un <b>tableau de bord</b> (qui est en poste, en repos ou absent, la présence des 14 derniers jours, l’effectif par contrat) et ce qui est à traiter, sans courir après les fichiers.'),
        blocks=[('demandes.jpg', 'Les demandes, sans courir après', 'L’agent fait sa demande en deux clics ; le responsable d’équipe les regroupe par thème et envoie une seule demande à la direction, avec un message prêt à lire. La réponse s’applique à toutes les demandes.'),
                ('exports.jpg', 'De l’attachement à la facture', 'Les quantités viennent des jours réellement pointés ; l’attachement validé fige le mois ; la facture s’en déduit. Fiche de pointage, attachement et facture s’exportent en Excel et PDF.', True),
                ('completer.jpg', 'Pour le responsable d’équipe', 'Il pointe son équipe en un clic. Avec le pointage automatique, Sijil recopie chaque jour le pointage de la veille : il n’intervient que pour les changements.'),
                ('client.jpg', 'Le client informé', 'Un compte en lecture seule : le client suit le pointage et les attachements validés de son contrat, et laisse ses remarques.', True)],
        cards=[('Direction et RH', 'Une demande groupée par e-mail ; la réponse s’applique à toutes.'), ('Documents rangés', 'Fiches de paie, titres de congé, attestations : reconnus, classés par agent.'), ('Données protégées', 'Chaque entreprise dans son espace ; mots de passe jamais en clair.')],
        ctas=[('Se connecter à l’application', APP), ('Essayer la démo (demo / demo)', DEMO, BLUE), ('Ouvrir le manuel d’utilisation', MANUEL, BLUE)],
        sign=p('Identifiant et mot de passe : transmis par e-mail ou par votre responsable d’équipe. Nous restons à votre disposition pour une démonstration : <a href="mailto:' + X['MAIL'] + '">' + X['MAIL'] + '</a>.') + SIGN)
    D[('fr', 'relance')] = dict(
        title='Sijil — suite à notre message', pre='Un petit rappel : l’essai de Sijil est gratuit et prend deux minutes.', nomois=True,
        hero_t='Avez-vous pu regarder Sijil ?', hero_s='Un rappel rapide, au cas où notre premier message vous aurait échappé.',
        intro=p('Bonjour,') + p('Je me permets de revenir vers vous au sujet de ' + b('Sijil') + ' : la gestion du temps de travail et des rotations, et de la mise à disposition du personnel et du matériel, du bordereau des prix jusqu’à l’attachement et à la facture.') + p('Si vous n’avez qu’<b>une minute</b> : ouvrez la démonstration, identifiant <b>demo</b>, mot de passe <b>demo</b>. Vous y trouvez une entreprise fictive complète : pointage, demandes, documents, attachement. Rien n’est envoyé, tout peut être testé.'),
        blocks=[('mois.jpg', 'Le pointage du mois en un coup d’œil', 'Personnel et matériel dans la même grille, avec les prévisions selon la rotation, les soldes et les jours fériés.'), ('exports.jpg', 'Puis l’attachement et la facture', 'Calculés sur les jours réellement pointés, figés à la validation, en Excel et en PDF.', True)],
        ctas=[('Essayer la démo (demo / demo)', DEMO), ('Me répondre / demander un essai', FORM, BLUE)],
        sign=p('Si le moment n’est pas le bon, dites-le-moi simplement : je ne vous relancerai pas. Sinon, je vous propose une démonstration de 20 minutes sur votre propre cas — répondez à ce message ou écrivez à <a href="mailto:' + X['MAIL'] + '">' + X['MAIL'] + '</a>.') + SIGN)
    # ---------------------------------------------------------------- ENGLISH
    D[('en', 'premier-contact')] = dict(
        title='Sijil — managing seconded staff, from A to Z', pre='From the price schedule to the invoice: one tool. Try it right now.',
        hero_t='From the price schedule to the invoice, no re-keying', hero_s='Sijil manages working time and rotations, and the provision of staff and equipment for service contracts, from A to Z.',
        intro=p('Hello,') + p('Do you provide staff to your clients? Between Excel files, forgotten days, hand calculations and reminders, ' + b('every month-end costs time and invites errors') + '.') + p(b('Sijil') + ' links everything, from the contract price schedule to the statement of quantities and the invoice, with rotations (28/28, 14/14, 6/2…), requests and staff documents.') + p('You can try it right now, without an account: identifier <b>demo</b>, password <b>demo</b> (a complete fictional company, everything can be tested).'),
        blocks=[('exports.jpg', 'The statement and the invoice in a few clicks', 'Quantities come from the days recorded. You validate: the month is frozen. The attendance sheet, statement and invoice export to Excel and PDF, with your logo.'),
                ('client.jpg', 'A view-only client account', 'Your client follows the attendance of their contract, reads the validated statements and writes you a remark directly on the day concerned.', True),
                ('materiel.jpg', 'Equipment recorded like staff', 'Trucks, backhoe loaders, 4x4 vehicles: each machine has its row in the grid and its days in the statement, at the contract’s unit price.', True),
                ('jauge.jpg', 'Every request at a glance', 'A gauge shows where the request stands (received, management, answer, closed); the manager has a dashboard to follow everything.')],
        box='<b style="font-size:18px">Free trial, no commitment</b><br><span style="color:#BFEDEC">A one-click demo, or a trial company in your name.</span>',
        ctas=[('Try the demo (demo / demo)', DEMO), ('Ask for my free trial', FORM, BLUE), ('Open the user manual', MANUEL, BLUE)],
        sign=p('I would be glad to give you a 20-minute demonstration on your own case. Simply reply to this message or write to us: <a href="mailto:' + X['MAIL'] + '">' + X['MAIL'] + '</a>.') + SIGN)
    D[('en', 'direction')] = dict(
        title='Sijil — presentation for management', pre='Attendance, requests, documents, statement and invoice: what Sijil brings to management and HR.',
        hero_t='A clear view of staff and contract', hero_s='Attendance, requests, documents, statement and invoice in one place, for management and for the field alike.',
        intro=p('Hello,') + p('We are pleased to introduce ' + b('Sijil') + ', the tool that replaces scattered files and messages. It manages the attendance of staff and equipment, then the contract’s statement of quantities and invoice that follow from it.') + p('For management: a <b>dashboard</b> (who is working, resting or absent, attendance over the last 14 days, headcount per contract) and what needs handling, without chasing files.'),
        blocks=[('demandes.jpg', 'Requests, without the chasing', 'The agent makes a request in two clicks; the team manager groups them by theme and sends a single request to management, with a ready-to-read message. The answer applies to all the requests.'),
                ('exports.jpg', 'From the statement to the invoice', 'Quantities come from the days actually recorded; the validated statement freezes the month; the invoice follows from it. Attendance sheet, statement and invoice export to Excel and PDF.', True),
                ('completer.jpg', 'For the team manager', 'They record their team’s attendance in one click. With automatic attendance, Sijil copies the previous day’s record every day: they only step in for changes.'),
                ('client.jpg', 'The client kept informed', 'A view-only account: the client follows the attendance and validated statements of their contract, and leaves remarks.', True)],
        cards=[('Management and HR', 'One grouped request by e-mail; the answer applies to all.'), ('Documents filed', 'Pay slips, leave vouchers, attestations: recognised, filed by agent.'), ('Protected data', 'Each company in its own space; passwords never stored in clear.')],
        ctas=[('Sign in to the application', APP), ('Try the demo (demo / demo)', DEMO, BLUE), ('Open the user manual', MANUEL, BLUE)],
        sign=p('Identifier and password: sent by e-mail or by your team manager. We remain at your disposal for a demonstration: <a href="mailto:' + X['MAIL'] + '">' + X['MAIL'] + '</a>.') + SIGN)
    D[('en', 'relance')] = dict(
        title='Sijil — following up on our message', pre='A quick reminder: trying Sijil is free and takes two minutes.', nomois=True,
        hero_t='Did you get a chance to look at Sijil?', hero_s='A quick reminder, in case our first message slipped past you.',
        intro=p('Hello,') + p('I am following up about ' + b('Sijil') + ': working-time and rotation management, and the provision of staff and equipment, from the price schedule to the statement and the invoice.') + p('If you only have <b>one minute</b>: open the demo, identifier <b>demo</b>, password <b>demo</b>. You will find a complete fictional company: attendance, requests, documents, statement. Nothing is sent, everything can be tested.'),
        blocks=[('mois.jpg', 'The month’s attendance at a glance', 'Staff and equipment in the same grid, with forecasts based on the rotation, balances and public holidays.'), ('exports.jpg', 'Then the statement and the invoice', 'Calculated on the days actually recorded, frozen at validation, in Excel and PDF.', True)],
        ctas=[('Try the demo (demo / demo)', DEMO), ('Reply / ask for a trial', FORM, BLUE)],
        sign=p('If now is not the right time, just tell me: I will not follow up again. Otherwise, I would be glad to give you a 20-minute demonstration on your own case — reply to this message or write to <a href="mailto:' + X['MAIL'] + '">' + X['MAIL'] + '</a>.') + SIGN)
    # ---------------------------------------------------------------- العربية
    D[('ar', 'premier-contact')] = dict(
        title='Sijil — تسيير الأعوان المقدَّمين من الألف إلى الياء', pre='من جدول الأسعار إلى الفاتورة: أداة واحدة. جرّبوها الآن.',
        hero_t='من جدول الأسعار إلى الفاتورة دون إعادة إدخال', hero_s='يسيّر Sijil وقت العمل والتناوب، وتقديم الأعوان والعتاد في إطار عقود الخدمات، من الألف إلى الياء.',
        intro=p('مرحبًا،') + p('هل تقدّمون أعوانًا لزبائنكم؟ بين ملفات Excel والأيام المنسية والحسابات اليدوية والتذكيرات، ' + b('تكلّفكم نهاية كل شهر وقتًا وتعرّضكم للخطأ') + '.') + p(b('Sijil') + ' يربط كل شيء، من جدول أسعار العقد إلى كشف الإنجاز والفاتورة، مع التناوب (28/28 و14/14 و6/2…) والطلبات ووثائق الأعوان.') + p('يمكنكم تجربته الآن دون حساب: المعرّف <b>demo</b> وكلمة المرور <b>demo</b> (مؤسسة خيالية كاملة، يمكن تجربة كل شيء).'),
        blocks=[('exports.jpg', 'كشف الإنجاز والفاتورة ببضع نقرات', 'تأتي الكميات من الأيام المسجَّلة. تعتمدون فيُجمَّد الشهر. وتُصدَّر ورقة الحضور وكشف الإنجاز والفاتورة بصيغة Excel وPDF مع شعاركم.'),
                ('client.jpg', 'حساب زبون للاطلاع فقط', 'يتابع زبونكم حضور عقده ويطّلع على كشوف الإنجاز المعتمدة ويكتب لكم ملاحظة على اليوم المعني مباشرة.', True),
                ('materiel.jpg', 'العتاد يُسجَّل كالأعوان', 'شاحنات وحفّارات مجرفية ومركبات 4x4: لكل آلية سطرها في الجدول وأيامها في كشف الإنجاز بسعر الوحدة في العقد.', True),
                ('jauge.jpg', 'كل طلب في لمحة', 'يبيّن مؤشّر مرحلة الطلب (مستلمة، الإدارة، الرد، مغلق)؛ ولدى المسؤول لوحة متابعة لكل شيء.')],
        box='<b style="font-size:18px">تجربة مجانية دون التزام</b><br><span style="color:#BFEDEC">تجربة بنقرة واحدة، أو مؤسسة تجريبية باسمكم.</span>',
        ctas=[('جرّبوا التجربة (demo / demo)', DEMO), ('اطلبوا تجربتي المجانية', FORM, BLUE), ('افتحوا دليل الاستعمال', MANUEL, BLUE)],
        sign=p('يسعدني أن أقدّم لكم عرضًا مدته 20 دقيقة على حالتكم الخاصة. يكفي أن تردّوا على هذه الرسالة أو تراسلونا على: <a href="mailto:' + X['MAIL'] + '">' + X['MAIL'] + '</a>.') + SIGN)
    D[('ar', 'direction')] = dict(
        title='Sijil — عرض موجّه للإدارة', pre='الحضور والطلبات والوثائق وكشف الإنجاز والفاتورة: ما يقدّمه Sijil للإدارة وللموارد البشرية.',
        hero_t='رؤية واضحة للأعوان والعقد', hero_s='الحضور والطلبات والوثائق وكشف الإنجاز والفاتورة في مكان واحد، للإدارة كما للميدان.',
        intro=p('مرحبًا،') + p('يسعدنا أن نقدّم لكم ' + b('Sijil') + '، الأداة التي تعوّض الملفات والرسائل المبعثرة. فهي تسيّر حضور الأعوان والعتاد، ثم كشف الإنجاز والفاتورة المترتبين عنه.') + p('بالنسبة للإدارة: <b>لوحة متابعة</b> (من هو في العمل أو في الراحة أو غائب، والحضور خلال آخر 14 يومًا، والتعداد حسب العقد) وما يجب معالجته، دون مطاردة الملفات.'),
        blocks=[('demandes.jpg', 'الطلبات دون مطاردة', 'يقدّم العون طلبه بنقرتين؛ ويجمّعها رئيس الفريق حسب الموضوع ويرسل طلبًا واحدًا إلى الإدارة مع رسالة جاهزة للقراءة. ويسري الرد على جميع الطلبات.'),
                ('exports.jpg', 'من كشف الإنجاز إلى الفاتورة', 'تأتي الكميات من الأيام المسجَّلة فعلًا؛ والكشف المعتمد يجمّد الشهر؛ والفاتورة تُستخلص منه. وتُصدَّر ورقة الحضور والكشف والفاتورة بصيغة Excel وPDF.', True),
                ('completer.jpg', 'لرئيس الفريق', 'يسجّل حضور فريقه بنقرة واحدة. ومع الحضور التلقائي ينسخ Sijil كل يوم تسجيل اليوم السابق: ولا يتدخل إلا عند التغييرات.'),
                ('client.jpg', 'الزبون على اطلاع', 'حساب للاطلاع فقط: يتابع الزبون حضور عقده وكشوف الإنجاز المعتمدة ويترك ملاحظاته.', True)],
        cards=[('الإدارة والموارد البشرية', 'طلب مجمَّع واحد بالبريد الإلكتروني؛ ويسري الرد على الجميع.'), ('وثائق مصنَّفة', 'كشوف الأجور وسندات العطل والشهادات: يُتعرَّف عليها وتُصنَّف حسب العون.'), ('بيانات محمية', 'كل مؤسسة في فضائها؛ وكلمات المرور لا تُحفظ بوضوح أبدًا.')],
        ctas=[('الدخول إلى التطبيق', APP), ('جرّبوا التجربة (demo / demo)', DEMO, BLUE), ('افتحوا دليل الاستعمال', MANUEL, BLUE)],
        sign=p('المعرّف وكلمة المرور: تُرسَلان بالبريد الإلكتروني أو عن طريق رئيس فريقكم. ونبقى رهن إشارتكم لتقديم عرض: <a href="mailto:' + X['MAIL'] + '">' + X['MAIL'] + '</a>.') + SIGN)
    D[('ar', 'relance')] = dict(
        title='Sijil — متابعة لرسالتنا', pre='تذكير بسيط: تجربة Sijil مجانية وتستغرق دقيقتين.', nomois=True,
        hero_t='هل تسنّى لكم الاطلاع على Sijil؟', hero_s='تذكير سريع، في حال فاتتكم رسالتنا الأولى.',
        intro=p('مرحبًا،') + p('أعود إليكم بخصوص ' + b('Sijil') + ': تسيير وقت العمل والتناوب وتقديم الأعوان والعتاد، من جدول الأسعار إلى كشف الإنجاز والفاتورة.') + p('إن لم يكن لديكم سوى <b>دقيقة واحدة</b>: افتحوا التجربة، المعرّف <b>demo</b> وكلمة المرور <b>demo</b>. ستجدون مؤسسة خيالية كاملة: حضور وطلبات ووثائق وكشف إنجاز. لا يُرسل أي شيء، ويمكن تجربة كل شيء.'),
        blocks=[('mois.jpg', 'حضور الشهر في لمحة', 'الأعوان والعتاد في الجدول نفسه، مع التوقعات حسب التناوب والأرصدة والعطل الرسمية.'), ('exports.jpg', 'ثم كشف الإنجاز والفاتورة', 'محسوبان على الأيام المسجَّلة فعلًا، ومجمَّدان عند الاعتماد، بصيغة Excel وPDF.', True)],
        ctas=[('جرّبوا التجربة (demo / demo)', DEMO), ('الرد / طلب تجربة', FORM, BLUE)],
        sign=p('إذا لم يكن الوقت مناسبًا فأخبروني ببساطة: ولن أعاود الاتصال. وإلا يسعدني أن أقدّم لكم عرضًا مدته 20 دقيقة على حالتكم الخاصة — ردّوا على هذه الرسالة أو راسلوا <a href="mailto:' + X['MAIL'] + '">' + X['MAIL'] + '</a>.') + SIGN)
    return D[(lang, typ)]

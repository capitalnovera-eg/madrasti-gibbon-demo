<?php
/**
 * Turns a stock Gibbon v30 demo dataset into an Egyptian Arabic school.
 * Run once against a freshly imported gibbon.sql + gibbon_demo.sql.
 * Usage: php arabicize.php <socket-or-host> <user> <password> <database>
 */
$socket = $argv[1] ?? '/var/run/mysqld/mysqld.sock';
$user   = $argv[2] ?? 'root';
$pass   = $argv[3] ?? '';
$db     = $argv[4] ?? 'gibbon';

$dsn = strpos($socket, '/') === 0
    ? "mysql:unix_socket=$socket;dbname=$db;charset=utf8mb4"
    : "mysql:host=$socket;dbname=$db;charset=utf8mb4";
$pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$pdo->exec('SET NAMES utf8mb4');
$pdo->exec("SET SESSION sql_mode=''");

$sur = ['الشريف','عبد الرحمن','الجندي','منصور','سليمان','فتحي','عبد العزيز','حسن','إبراهيم','مصطفى','الشافعي','رمضان','سعيد','عوض','قاسم','نصر','زكي','شعبان','بدوي','غانم','حجازي','عثمان','صابر','رشدي','الشناوي','العشري','مرسي','زايد','الطوخي','سليم','عرفة','لطفي','كامل','عادل','النجار','الحداد','الخولي','سيف','الدسوقي','الغزالي','الحلواني','الطحاوي','الشامي','المنشاوي','الفولي','البنا','الجزار','الحسيني','السيد','عبد الفتاح','أمين','بركات','توفيق','جمعة','حمدي','خليل','درويش','رزق','سالم','شوقي','صديق','عابدين','علي','غنيم','فرج','قنديل','كمال','ماهر','نبيل','هلال','وهاب','يوسف'];
$m = ['أحمد','محمد','عمر','يوسف','علي','مصطفى','خالد','طارق','سامي','هشام','كريم','إبراهيم','عمرو','ياسر','حسين','عبد الله','محمود','شريف','رامي','وليد','أشرف','سيد','رمضان','هاني','أيمن','بلال','زياد','مروان','نور الدين','أنس','حمزة','طه','معاذ','سيف','فارس','عادل','مجدي','صابر','حاتم','عماد','نبيل','شادي','تامر','حازم','رضا','عصام','فادي','مينا','أدهم','جمال','كمال','لؤي','مدحت','نادر','هيثم','وائل','ياسين','زين','عمران','صهيب','ضياء','علاء','فؤاد','مؤمن','باسم'];
$f = ['مريم','سلمى','فاطمة','نور','ياسمين','دينا','هبة','رانيا','منى','شيماء','أميرة','حنان','سارة','ندى','إيمان','نهى','رحمة','بسنت','ملك','جنة','مروة','أمنية','تسنيم','حبيبة','رقية','زينب','شهد','صفية','عبير','علا','غادة','فرح','قمر','كريمة','لينا','مي','نادية','هالة','وداد','آية','بسمة','تحية','ثريا','جميلة','حورية','خديجة','دعاء','رغد','زهرة','سعاد','شادية','صفاء','عائشة','فاتن','لطيفة','ماجدة','نجاة','هدى','وفاء','يسرا','أنغام','بشرى','تهاني','جهاد','حياة','رنا','زينة','سناء','شروق','عبلة','غدير','فريدة','قدرية','لمياء','منال','نسرين','هند','وسام','ياقوت'];
$cyc = function (array $pool, int $i) { return $pool[$i % count($pool)]; };

// 1. people: same surname -> same Arabic surname, so families stay together
$rows = $pdo->query("SELECT gibbonPersonID, surname, firstName, gender FROM gibbonPerson ORDER BY surname, firstName")->fetchAll(PDO::FETCH_ASSOC);
$surMap = []; $firstMap = []; $si = 0; $mi = 0; $fi = 0;
foreach ($rows as $r) {
    if (!isset($surMap[$r['surname']])) { $surMap[$r['surname']] = $cyc($sur, $si++); }
    $g = $r['gender'] === 'F' ? 'F' : 'M';
    $key = $g . '|' . $r['firstName'];
    if (!isset($firstMap[$key])) { $firstMap[$key] = $g === 'F' ? $cyc($f, $fi++) : $cyc($m, $mi++); }
}
$upd = $pdo->prepare("UPDATE gibbonPerson SET surname=?, firstName=?, preferredName=?, officialName=CONCAT(?, ' ', ?) WHERE gibbonPersonID=?");
$pdo->beginTransaction();
foreach ($rows as $r) {
    $g = $r['gender'] === 'F' ? 'F' : 'M';
    $fn = $firstMap[$g . '|' . $r['firstName']];
    $sn = $surMap[$r['surname']];
    $upd->execute([$sn, $fn, $fn, $fn, $sn, $r['gibbonPersonID']]);
}
$pdo->commit();

// 2. school identity + system settings
$set = $pdo->prepare("UPDATE gibbonSetting SET value=? WHERE scope='System' AND name=?");
foreach ([
    'systemName' => 'مدرسة النيل الدولية',
    'organisationName' => 'مدرسة النيل الدولية',
    'organisationNameShort' => 'النيل',
    'absolutePath' => '/var/www/html',
    'absoluteURL' => getenv('APP_URL') ?: 'http://localhost',
    'timezone' => 'Africa/Cairo',
    'country' => 'EG',
    'currency' => 'EGP',
    'installType' => 'Production',
    'statsCollection' => 'N',
    'cuttingEdgeCode' => 'N',
] as $k => $v) { $set->execute([$v, $k]); }

// 3. year groups -> Egyptian grades
$gmap = ['Y07'=>'السادس الابتدائي','Y08'=>'الأول الإعدادي','Y09'=>'الثاني الإعدادي','Y10'=>'الثالث الإعدادي','Y11'=>'الأول الثانوي','Y12'=>'الثاني الثانوي','Y13'=>'الثالث الثانوي'];
$up = $pdo->prepare("UPDATE gibbonYearGroup SET name=? WHERE gibbonYearGroupID=?");
foreach ($pdo->query("SELECT gibbonYearGroupID, nameShort FROM gibbonYearGroup")->fetchAll(PDO::FETCH_ASSOC) as $r) {
    if (isset($gmap[$r['nameShort']])) { $up->execute([$gmap[$r['nameShort']], $r['gibbonYearGroupID']]); }
}

// 4. courses and classes
$subj = ['Art'=>'الفنون','Chinese'=>'اللغة الفرنسية','Drama'=>'المسرح','Economics'=>'الاقتصاد','English'=>'اللغة الإنجليزية','Enrichment & Flow'=>'مهارات دراسية','Environmental Management'=>'العلوم البيئية','History'=>'التاريخ','Human Technologies'=>'تكنولوجيا المعلومات','Japanese'=>'التربية الدينية','Mathematics'=>'الرياضيات','Media Studies'=>'الإعلام','Physical Education'=>'التربية الرياضية','Science'=>'العلوم','Self Study'=>'مطالعة حرة','Spanish'=>'الحاسب الآلي'];
$cupd = $pdo->prepare("UPDATE gibbonCourse SET name=?, nameShort=? WHERE gibbonCourseID=?");
foreach ($pdo->query("SELECT gibbonCourseID, name FROM gibbonCourse")->fetchAll(PDO::FETCH_ASSOC) as $c) {
    if (preg_match('/^Year (\d+) (.+)$/u', $c['name'], $mm)) {
        $grade = $gmap['Y0' . $mm[1]] ?? ('صف ' . $mm[1]);
        $subject = $subj[$mm[2]] ?? $mm[2];
        $cupd->execute([$subject . ' — ' . $grade, mb_substr($subject, 0, 30), $c['gibbonCourseID']]);
    }
}
// free-learning courses have no year prefix; name them by school year to stay unique
$fl = $pdo->query("SELECT gibbonCourseID FROM gibbonCourse WHERE name LIKE 'Free Learning%' ORDER BY gibbonSchoolYearID, gibbonCourseID")->fetchAll(PDO::FETCH_COLUMN);
foreach ($fl as $id) {
    for ($i = 1; $i <= 12; $i++) {
        $name = 'أنشطة حرة' . ($i > 1 ? ' ' . $i : '');
        try { $cupd->execute([$name, 'أنشطة' . ($i > 1 ? ' ' . $i : ''), $id]); break; } catch (PDOException $e) { continue; }
    }
}
$cunames = $pdo->query("SELECT gibbonCourseID, name FROM gibbonCourse")->fetchAll(PDO::FETCH_KEY_PAIR);
$kupd = $pdo->prepare("UPDATE gibbonCourseClass SET name=? WHERE gibbonCourseClassID=?");
foreach ($pdo->query("SELECT gibbonCourseClassID, name, gibbonCourseID FROM gibbonCourseClass")->fetchAll(PDO::FETCH_ASSOC) as $k) {
    $base = $cunames[$k['gibbonCourseID']] ?? $k['name'];
    $new = preg_match('/\.(\d+)$/', $k['name'], $mm) ? $base . '.' . $mm[1] : $base;
    $kupd->execute([mb_substr($new, 0, 20), $k['gibbonCourseClassID']]);
}

// 5. departments and houses
foreach (['Science'=>'العلوم','The Arts'=>'الفنون','Humanities'=>'المواد الأدبية','English'=>'اللغة الإنجليزية','Languages'=>'اللغات','Physical Education'=>'التربية الرياضية','Finance'=>'الشؤون المالية','Library'=>'المكتبة','IT Services'=>'تقنية المعلومات','Pastoral'=>'شؤون الطلاب'] as $en => $ar) {
    $pdo->prepare("UPDATE gibbonDepartment SET name=?, nameShort=? WHERE name=?")->execute([$ar, mb_substr($ar, 0, 20), $en]);
}
foreach (['Ming'=>'النيل','Song'=>'الأهرام','Tang'=>'القاهرة'] as $en => $ar) {
    $pdo->prepare("UPDATE gibbonHouse SET name=?, nameShort=? WHERE name=?")->execute([$ar, $ar, $en]);
}

// 6. Arabic is the only language, so nobody lands in English
$pdo->exec("UPDATE gibboni18n SET systemDefault='N', active='N'");
$pdo->exec("UPDATE gibboni18n SET systemDefault='Y', active='Y' WHERE code='ar_SA'");

// 7. admin account
if (!$pdo->query("SELECT gibbonPersonID FROM gibbonPerson WHERE username='admin'")->fetchColumn()) {
    $salt = substr(bin2hex(random_bytes(16)), 0, 23);
    $hash = hash('sha256', $salt . (getenv('DEMO_ADMIN_PASSWORD') ?: 'gibbon'));
    $pdo->prepare("INSERT INTO gibbonPerson SET gibbonPersonID=1, title='Mr.', surname='مسؤول النظام', firstName='أدمن', preferredName='أدمن', officialName='أدمن مسؤول النظام', username='admin', passwordStrong=?, passwordStrongSalt=?, status='Full', canLogin='Y', passwordForceReset='N', gibbonRoleIDPrimary='001', gibbonRoleIDAll='001', email='admin@nile.school', gender='M', dateStart=NOW(), dateEnd=NULL")->execute([$hash, $salt]);
    $pdo->exec("INSERT INTO gibbonStaff SET gibbonPersonID=1, type='Teaching'");
}

echo "people=" . $pdo->query("SELECT COUNT(*) FROM gibbonPerson")->fetchColumn()
   . " students=" . $pdo->query("SELECT COUNT(*) FROM gibbonStudentEnrolment")->fetchColumn()
   . " languages=" . $pdo->query("SELECT COUNT(*) FROM gibboni18n WHERE active='Y'")->fetchColumn() . "\n";

<?php
declare(strict_types=1);
require __DIR__ . '/../../backend/api/conference/records.php';
$db = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
conferenceEnsureSchema($db);
conferenceEnsureSchema($db);
$checks = 0;
function check(bool $result, string $message): void { global $checks; if (!$result) throw new RuntimeException($message); ++$checks; }
function rejects(callable $run, string $class): void { try { $run(); } catch (Throwable $e) { check($e instanceof $class, 'Wrong rejection type: ' . get_class($e)); return; } throw new RuntimeException('Expected rejection'); }
$body = ['fullName'=>'Test Guest', 'organisation'=>'Test Institution', 'designation'=>'', 'email'=>'guest@example.test', 'phone'=>'+91 99999 00000', 'cityDistrict'=>'Hyderabad', 'attendance'=>'attending', 'invitationConfirmed'=>true, 'requestKey'=>'cccccccc-0000-4000-8000-000000000001'];
$valid = conferenceValidate($body);
check($valid['phone']==='+919999900000', 'Phone normalization');
$saved = conferenceSave($db,$valid,[]);
check((bool)preg_match('/^HCCF27-[A-F0-9]{10}$/',$saved['reference']), 'Reference format');
$editable = [$valid['requestKey']=>$saved['id']];
$retry = conferenceSave($db,$valid,$editable);
check($retry['reference']===$saved['reference'], 'Retry preserves reference');
check((int)$db->query('SELECT COUNT(*) FROM conference_rsvps')->fetchColumn()===1, 'Retry does not create duplicate');
$valid['attendance']='declined';
$valid['fullName']="O'Brien <script>test</script>";
conferenceSave($db,$valid,$editable);
$rows=conferenceAdminRows($db);
check($rows[0]['attendance']==='declined', 'Edit updates attendance');
check($rows[0]['full_name']===$valid['fullName'], 'Names safely stored as data');
check(!isset($rows[0]['request_key']), 'Edit key excluded from dashboard/export');
check($rows[0]['reference']===$saved['reference'], 'Admin reference matches confirmation');
rejects(fn()=>conferenceSave($db,$valid,[]),DomainException::class);
$duplicate=$valid; $duplicate['requestKey']='cccccccc-0000-4000-8000-000000000002';
rejects(fn()=>conferenceSave($db,$duplicate,[]),DomainException::class);
check((int)$db->query('SELECT COUNT(*) FROM conference_rsvps')->fetchColumn()===1, 'Rejected requests do not add records');
foreach (['fullName'=>'', 'organisation'=>[], 'email'=>'invalid', 'phone'=>'123', 'cityDistrict'=>str_repeat('a',121), 'attendance'=>'maybe', 'invitationConfirmed'=>'true', 'requestKey'=>'invalid'] as $key=>$value) {
    $invalid=$body; $invalid[$key]=$value;
    rejects(fn()=>conferenceValidate($invalid), InvalidArgumentException::class);
}
$unicode=$body; $unicode['fullName']='అతిథి';
check(conferenceValidate($unicode)['fullName']==='అతిథి', 'Unicode names accepted');
$long=$body; $long['organisation']=str_repeat('అ',161);
rejects(fn()=>conferenceValidate($long),InvalidArgumentException::class);
echo "$checks record checks passed\n";

<?php
declare(strict_types=1);
require_once __DIR__ . '/records.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');

function conferenceReply(array $data, int $status = 200): void {
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? '';
if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    conferenceReply(['success'=>false,'error'=>'Method not allowed.'],405);
}
$secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$expectedOrigin = ($secure ? 'https://' : 'http://') . ($_SERVER['HTTP_HOST'] ?? '');
if (isset($_SERVER['HTTP_ORIGIN']) && $_SERVER['HTTP_ORIGIN'] !== $expectedOrigin) {
    conferenceReply(['success'=>false,'error'=>'Please open the RSVP page on the HUManity website.'],403);
}
session_name('humanity_conference_rsvp');
session_set_cookie_params(['lifetime'=>0,'path'=>'/backend/api/conference/','secure'=>$secure,'httponly'=>true,'samesite'=>'Lax']);
session_start();
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(32));
if (!isset($_SESSION['editable'])) $_SESSION['editable'] = [];
if (time() >= (new DateTimeImmutable('2027-01-11T00:00:00+05:30'))->getTimestamp()) {
    conferenceReply(['success'=>false,'error'=>'RSVP registration for this conference has closed. Please contact HUManity for assistance.'],410);
}

try {
    if ($method === 'POST') {
        if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) conferenceReply(['success'=>false,'error'=>'Please submit the RSVP using this form.'],415);
        $raw = file_get_contents('php://input', false, null, 0, 8193);
        if ($raw === false || strlen($raw) > 8192) conferenceReply(['success'=>false,'error'=>'The submitted form is too large.'],413);
        $body = json_decode($raw, true);
        if (!is_array($body) || isset($body[0])) conferenceReply(['success'=>false,'error'=>'The submitted form could not be read.'],400);
        if (!is_string($body['csrf'] ?? null) || !hash_equals($_SESSION['csrf'], $body['csrf'])) conferenceReply(['success'=>false,'error'=>'Your form session expired. Please refresh and try again.'],403);
        if (!is_string($body['website'] ?? '') || ($body['website'] ?? '') !== '') conferenceReply(['success'=>false,'error'=>'Your response could not be accepted. Please contact HUManity.'],400);
        // Bound repeated attempts within a session, without storing IP addresses.
        $attempts = array_values(array_filter($_SESSION['attempts'] ?? [], fn($stamp)=>$stamp > time()-600));
        if (count($attempts) >= 12) { header('Retry-After: 600'); conferenceReply(['success'=>false,'error'=>'Please wait a few minutes before trying again.'],429); }
        $attempts[] = time(); $_SESSION['attempts'] = $attempts;
        $data = conferenceValidate($body);
    }
    require_once __DIR__ . '/../config.php';
    $db = getDB();
    conferenceEnsureSchema($db);
    if ($method === 'GET') {
        $db->query('SELECT id FROM conference_rsvps LIMIT 0');
        conferenceReply(['success'=>true,'csrf'=>$_SESSION['csrf'],'event'=>CONFERENCE_EVENT]);
    }
    $saved = conferenceSave($db, $data, $_SESSION['editable']);
    $_SESSION['editable'][$data['requestKey']] = $saved['id'];
    try {
        require_once __DIR__.'/calendar.php';
        $id=$saved['id'];
        $_SESSION['invites'][$id] ??= [];
        $saved['calendar']=conferenceInvite($id,$data,$_SESSION['invites'][$id]);
    } catch (Throwable $e) {
        $saved['calendar']='failed';
    }
    try {
        require_once __DIR__.'/notifications.php';
        $_SESSION['mail'][$saved['id']] ??= [];
        $sent=conferenceNotifications($saved,$data,$_SESSION['mail'][$saved['id']]);
        $saved['confirmation']=$sent['confirmation'];
    } catch (Throwable $error) {
        $saved['confirmation']=false;
        error_log('Conference notification failed: '.$saved['reference']);
    }
    unset($saved['id']);
    conferenceReply(['success'=>true] + $saved);
} catch (InvalidArgumentException $error) {
    conferenceReply(['success'=>false,'error'=>$error->getMessage()],422);
} catch (DomainException $error) {
    conferenceReply(['success'=>false,'error'=>$error->getMessage()],409);
} catch (Throwable $error) {
    error_log('Conference RSVP could not be saved: ' . get_class($error));
    conferenceReply(['success'=>false,'error'=>'We could not save your RSVP right now. Please try again, or contact contact@humanityorg.foundation.'],503);
}

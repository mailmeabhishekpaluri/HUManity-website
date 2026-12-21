<?php
declare(strict_types=1);
require_once __DIR__.'/calendar.php';

function conferenceNotifications(array $saved, array $data, array &$state, ?callable $send=null): array {
    $send ??= 'conferenceSend';
    $isDepartment = ($data['eventId'] ?? CONFERENCE_EVENT) === 'telangana-cci-department-2027';
    $yes = $data['attendance']==='attending';
    $status = $yes ? 'Attending' : 'Unable to attend';
    $ref = $saved['reference'];
    $from = 'HUManity Foundation <'.RSVP_HOST.'>';
    $base = 'https://humanityorg.foundation';
    $title = RSVP_TITLE;
    $map = RSVP_MAP;
    $invite = $isDepartment ? '' : 'https://wa.me/?text='.rawurlencode(($yes ? 'I’m attending the ' : 'I’d like to invite you to the ').$title." at T-Works, Hyderabad on Sunday, 10 January 2027, from 9 a.m. until lunch. I’m supporting HUManity Foundation’s work with rural childcare homes (orphanages) in Telangana. Your network could help these homes find lasting support. Would you like to join?\n\nPlease RSVP here: ".$base.'/conference-registration/');
    $heading = $yes ? 'Your RSVP is confirmed' : 'Thank you for letting us know';
    $copy = $isDepartment
        ? ($yes ? 'Your department RSVP has been recorded. We look forward to welcoming district teams and child-care partners at T-Works. Your calendar invitation will arrive separately.' : 'We’ve recorded that you won’t be able to attend. Thank you for taking the time to reply.')
        : ($yes ? 'We look forward to meeting you and the teams from 10 childcare institutions across 10 districts of Telangana. Your calendar invitation will arrive separately.' : 'We’ve recorded that you won’t be able to attend. Thank you for taking the time to reply.');
    $name = htmlspecialchars($data['fullName'],ENT_QUOTES,'UTF-8');
    $scheduleHtml = $isDepartment ? '9 a.m.–5 p.m. IST · Breakfast, conference, lunch &amp; afternoon facilitation (2–5 p.m.)' : '9 a.m.–2 p.m. IST · Breakfast, conference, high tea and lunch<br>2–5 p.m. IST · Optional Agency Building Workshop';
    $scheduleText = $isDepartment ? 'Full day, 9 a.m.–5 p.m. IST, including breakfast, conference, lunch and afternoon facilitation from 2–5 p.m.' : '9 a.m.–2 p.m. IST including breakfast, high tea and lunch. Optional Agency Building Workshop 2–5 p.m. IST.';
    $inviteBlock = $isDepartment ? '' : '<p>Know someone who could support a rural childcare home? Send them a personal invitation.</p><a href="'.$invite.'" style="background:#ffbc25;color:#082d40;padding:12px 16px;display:inline-block;border-radius:8px;text-decoration:none;font-weight:bold">Invite someone on WhatsApp</a>';
    $html = <<<HTML
<div style="background:#f6f5ef;padding:18px 8px;font:16px/1.6 Arial,sans-serif;color:#082d40">
<div style="max-width:560px;margin:auto;background:white;border-radius:16px;overflow:hidden">
<div style="padding:20px 26px;background:#082d40;color:white;border-bottom:5px solid #ffbc25">
<strong style="color:#ffbc25">HUManity Foundation</strong>
<h1 style="font-size:24px;line-height:1.3;margin:12px 0">$heading</h1>$title</div>
<div style="padding:24px"><strong>Dear $name,</strong><p>$copy</p>
<p style="background:#eef6f8;padding:14px"><strong>Sunday, 10 January 2027</strong><br>T-Works, Raidurgam, Hyderabad<br>$scheduleHtml<br><a href="$map" style="color:#08658a">Get directions on Google Maps</a></p>
<p>RSVP reference <strong>$ref</strong></p>
$inviteBlock
<p style="font-size:13px">For changes, reply to this email with your RSVP reference.<br>HUManity Foundation · Uplifting Mankind</p></div></div></div>
HTML;
    $inviteText = $invite ? "\nInvite someone on WhatsApp: $invite" : '';
    $guestText = "Dear ".$data['fullName'].",\n$copy\n$title\nSunday, 10 January 2027, $scheduleText\nT-Works, Raidurgam, Hyderabad\n$map\nReference: $ref$inviteText\nHUManity Foundation";
    $guest=['from'=>$from,'to'=>[$data['email']],'subject'=>$heading.' | HUManity Foundation · 10 January 2027','html'=>$html,'text'=>$guestText];
    $adminTab = $isDepartment ? 'department_rsvps' : 'conference_rsvps';
    $invitationType = $isDepartment ? 'Department invitation' : 'Partner invitation';
    $admin = [
        'from' => $from,
        'to' => [RSVP_HOST, 'abhishek@humanityorg.foundation'],
        'subject' => "New $invitationType RSVP · $status · $ref",
        'text' => "$title\n$invitationType · $status\nReference: $ref\n\n" .
            "Name: {$data['fullName']}\nOrganisation: {$data['organisation']}\n" .
            "Role: {$data['designation']}\nDistrict / city: {$data['cityDistrict']}\n" .
            "Email: {$data['email']}\nPhone: {$data['phone']}\n\n" .
            "View responses: $base/backend/admin.php?tab=$adminTab",
    ];
    // Notify the organiser for new or changed responses, without duplicating an identical retry.
    $adminIdentity = hash('sha256', $admin['text']);
    if (($state['adminIdentity'] ?? null) !== $adminIdentity) {
        $state['adminIdentity'] = $adminIdentity;
        $state['adminVersion'] = ($state['adminVersion'] ?? 0) + 1;
        $state['admin'] = $admin;
        if ($state['adminVersion'] > 1) {
            $state['admin']['subject'] = "Updated $invitationType RSVP · $status · $ref";
        }
    }
    $identity = hash('sha256', $data['email'].'|'.$status);
    if (($state['identity'] ?? null) !== $identity) {
        $state['identity'] = $identity;
        $state['version'] = ($state['version'] ?? 0) + 1;
        $state['guest'] = $guest;
    }
    // Send organiser alerts first. Space provider calls after the separate calendar invite.
    foreach (['admin','guest'] as $kind) {
        if ($state[$kind] === true) continue;
        $version = $kind === 'admin' ? $state['adminVersion'] : $state['version'];
        $key = 'rsvp-'.$saved['id'].'-'.$kind.'-'.$version;
        if ($send === 'conferenceSend') usleep(1100000);
        try {
            if ($send($state[$kind], $key)) {
                $state[$kind] = true;
                continue;
            }
        } catch (Throwable $error) {
            // A failed send must not prevent the other notification from being attempted.
        }
        error_log("Conference email failed: $kind $ref");
    }
    return ['confirmation'=>$state['guest']===true,'organiser'=>$state['admin']===true];
}

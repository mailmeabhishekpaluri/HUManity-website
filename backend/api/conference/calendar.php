<?php
declare(strict_types=1);
const RSVP_MAP = 'https://www.google.com/maps/search/?api=1&query=T-Works%2C+Raidurgam%2C+Hyderabad%2C+Telangana+500081';
const RSVP_HOST = 'contact@humanityorg.foundation';
const RSVP_TITLE = 'Telangana Stakeholder Conference for Child Care Institutions';

function conferenceMessage(string $id, string $email, int $seq, bool $cancel, bool $isDepartment=false): array {
    $method = $cancel ? 'CANCEL' : 'REQUEST';
    $status = $cancel ? 'CANCELLED' : 'CONFIRMED';
    $end = $isDepartment ? '20270110T113000Z' : '20270110T083000Z';
    $description = $isDepartment
        ? 'HUManity Foundation | Full-day conference: breakfast from 9 a.m., conference, lunch and afternoon facilitation from 2–5 p.m. for CCI representatives and district officers to share experiences, challenges and recommendations.\\nDirections: '.RSVP_MAP
        : 'HUManity Foundation | Breakfast at 9 a.m. IST, high tea and lunch. Optional Agency Building Workshop after lunch until 5 p.m. IST\\nDirections: '.RSVP_MAP;
    $lines = ['BEGIN:VCALENDAR','VERSION:2.0','PRODID:-//HUManity Foundation//Conference 2027//EN',
        'METHOD:'.$method,'BEGIN:VEVENT','UID:cci27-'.$id.'@humanityorg.foundation',
        'SEQUENCE:'.$seq,'DTSTAMP:'.gmdate('Ymd\\THis\\Z'),'DTSTART:20270110T033000Z','DTEND:'.$end,
        'SUMMARY:'.RSVP_TITLE,'LOCATION:T-Works\\, Raidurgam\\, Hyderabad\\, Telangana 500081',
        'DESCRIPTION:'.$description,
        'ORGANIZER;CN=HUManity Foundation:mailto:'.RSVP_HOST,
        'ATTENDEE;RSVP=FALSE;PARTSTAT=ACCEPTED:mailto:'.$email,'CLASS:PRIVATE','STATUS:'.$status,'END:VEVENT','END:VCALENDAR'];
    $ics = '';
    foreach ($lines as $line) $ics .= implode("\r\n ",str_split($line,73))."\r\n";
    $intro = $cancel ? 'Your RSVP has changed. Please remove this appointment from your calendar.' :
        'Thank you for joining us. Open the attached invitation to save the event in your calendar.';
    if (!$cancel && $isDepartment) $intro .= "\n\nFull-day conference · 9 a.m.–5 p.m. IST, including the afternoon facilitation session.";
    if (!$cancel && !$isDepartment) $intro .= "\n\nAdd the conference to Google Calendar: https://calendar.google.com/calendar/render?action=TEMPLATE&text=Telangana+Stakeholder+Conference+for+Child+Care+Institutions&dates=20270110T033000Z%2F20270110T083000Z&location=T-Works%2C+Raidurgam%2C+Hyderabad%2C+Telangana+500081&details=HUManity+Foundation+%C2%B7+https%3A%2F%2Fwww.google.com%2Fmaps%2Fsearch%2F%3Fapi%3D1%26query%3DT-Works%252C%2BRaidurgam%252C%2BHyderabad%252C%2BTelangana%2B500081\n\nOptional Agency Building Workshop after lunch until 5 p.m. IST. Add separately: https://calendar.google.com/calendar/render?action=TEMPLATE&text=Optional+Agency+Building+Workshop+%7C+HUManity+Foundation&dates=20270110T083000Z%2F20270110T113000Z&location=T-Works%2C+Raidurgam%2C+Hyderabad%2C+Telangana+500081&details=HUManity+Foundation+%C2%B7+https%3A%2F%2Fwww.google.com%2Fmaps%2Fsearch%2F%3Fapi%3D1%26query%3DT-Works%252C%2BRaidurgam%252C%2BHyderabad%2C%2BTelangana%2B500081";
    $schedule = $isDepartment ? 'Full day · 9 a.m.–5 p.m. IST, including breakfast, conference, lunch and afternoon facilitation from 2–5 p.m.' : '9 a.m. until lunch · Breakfast, conference, high tea and lunch. Optional Agency Building Workshop after lunch until 5 p.m. IST.';
    return ['from'=>'HUManity Foundation <'.RSVP_HOST.'>', 'to'=>[$email],
        'subject'=>($cancel?'RSVP withdrawn — ':'Your invitation — ').RSVP_TITLE,
        'text'=>$intro."\n\n".RSVP_TITLE."\nSunday, 10 January 2027 · ".$schedule."\nT-Works, Raidurgam, Hyderabad 500081\nDirections: ".RSVP_MAP."\n\nHUManity Foundation",
        'attachments'=>[['filename'=>'HUManity-conference.ics','content'=>base64_encode($ics),'content_type'=>'text/calendar; method='.$method.'; charset=UTF-8']]];
}

function conferenceSend(array $message, string $key): bool {
    if (!defined('RESEND_API_KEY') || !RESEND_API_KEY || !function_exists('curl_init')) return false;
    $ch = curl_init('https://api.resend.com/emails');
    curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>7,
        CURLOPT_HTTPHEADER=>['Authorization: Bearer '.RESEND_API_KEY,'Content-Type: application/json','Idempotency-Key: '.$key],
        CURLOPT_POSTFIELDS=>json_encode($message)]);
    $response = curl_exec($ch);
    return curl_getinfo($ch,CURLINFO_HTTP_CODE)===200 && !empty(json_decode((string)$response,true)['id']);
}

// Keep each attendee's calendar sequence and any pending retry with their RSVP session.
function conferenceInvite(string $id, array $data, array &$state, ?callable $send=null): string {
    $send ??= 'conferenceSend';
    $target = $data['attendance']==='attending' ? $data['email'] : '';
    $isDepartment = ($data['eventId'] ?? CONFERENCE_EVENT) === 'telangana-cci-department-2027';
    while (isset($state['pending']) || ($state['email']??'')!==$target) {
        if (!isset($state['pending'])) {
            $old = $state['email']??'';
            $seq = ($state['seq']??-1)+1;
            $state['pending'] = ['message'=>conferenceMessage($id,$old?:$target,$seq,$old!=='',$isDepartment),
                'next'=>$old!==''?'':$target,'seq'=>$seq];
        }
        $job=$state['pending'];
        if (!$send($job['message'],'conference-'.$id.'-'.$job['seq'])) return 'failed';
        $state=['email'=>$job['next'],'seq'=>$job['seq']];
    }
    return $target===''?'none':'sent';
}

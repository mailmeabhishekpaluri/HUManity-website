<?php
declare(strict_types=1);

const CONFERENCE_EVENT = 'telangana-cci-2027';
const CONFERENCE_CONSENT = 'conference-rsvp-v1';

function conferenceEnsureSchema(PDO $db): void {
    $suffix = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4' : '';
    $db->exec("CREATE TABLE IF NOT EXISTS conference_rsvps (
        id VARCHAR(32) PRIMARY KEY,
        event_id VARCHAR(40) NOT NULL,
        request_key VARCHAR(36) NOT NULL,
        full_name VARCHAR(120) NOT NULL,
        organisation VARCHAR(160) NOT NULL,
        designation VARCHAR(120) NOT NULL,
        email VARCHAR(254) NOT NULL,
        phone VARCHAR(24) NOT NULL,
        city_district VARCHAR(120) NOT NULL,
        attendance VARCHAR(16) NOT NULL,
        invitation_confirmed SMALLINT NOT NULL DEFAULT 1,
        consent_version VARCHAR(40) NOT NULL,
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        UNIQUE (event_id, request_key),
        UNIQUE (event_id, email)
    )" . $suffix);
}

function conferenceField(array $body, string $key, int $max, bool $required = true): string {
    if (!is_string($body[$key] ?? null)) throw new InvalidArgumentException('Please check the form and complete the required details.');
    $value = trim(preg_replace('/[\r\n\t]+/u', ' ', $body[$key]) ?? '');
    if (($required && $value === '') || !preg_match('//u', $value) || strlen($value) > $max * 4 || preg_match('/[\x00-\x1F\x7F]/u', $value)) {
        throw new InvalidArgumentException('Please check the form and complete the required details.');
    }
    $length = function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : preg_match_all('/./us', $value);
    if ($length > $max) throw new InvalidArgumentException('One of your entries is too long. Please shorten it and try again.');
    return $value;
}

function conferenceValidate(array $body): array {
    $data = [];
    $data['eventId'] = $body['eventId'] ?? CONFERENCE_EVENT;
    if (!is_string($data['eventId']) || !in_array($data['eventId'], [CONFERENCE_EVENT, 'telangana-cci-department-2027'], true)) throw new InvalidArgumentException('Please refresh the page and try again.');
    foreach (['fullName'=>120, 'organisation'=>160, 'designation'=>120, 'email'=>254, 'phone'=>24, 'cityDistrict'=>120] as $key=>$limit) {
        $required = $key !== 'designation' && !($key === 'organisation' && $data['eventId'] === 'telangana-cci-department-2027');
        $data[$key] = conferenceField($body, $key, $limit, $required);
    }
    if (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) throw new InvalidArgumentException('Please enter a valid email address.');
    $data['email'] = strtolower($data['email']);
    $data['phone'] = preg_replace('/[\s()\-]/', '', $data['phone']);
    if (!preg_match('/^\+?[0-9]{10,15}$/', $data['phone'])) throw new InvalidArgumentException('Please enter a valid mobile number, including your country code if outside India.');
    $data['attendance'] = $body['attendance'] ?? null;
    if (!in_array($data['attendance'], ['attending', 'declined'], true)) throw new InvalidArgumentException('Please tell us whether you will attend.');
    if (($body['invitationConfirmed'] ?? false) !== true) throw new InvalidArgumentException('Please confirm that you have been invited and may be contacted about the conference.');
    $data['requestKey'] = $body['requestKey'] ?? null;
    if (!is_string($data['requestKey']) || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/i', $data['requestKey'])) {
        throw new InvalidArgumentException('Please refresh the page and try again.');
    }
    return $data;
}

function conferenceSave(PDO $db, array $data, array $editable): array {
    $db->beginTransaction();
    try {
        $find = $db->prepare('SELECT id FROM conference_rsvps WHERE event_id=? AND request_key=?');
        $find->execute([$data['eventId'], $data['requestKey']]);
        $id = $find->fetchColumn();
        $now = gmdate('Y-m-d H:i:s');
        $values = [$data['fullName'], $data['organisation'], $data['designation'], $data['email'], $data['phone'], $data['cityDistrict'], $data['attendance'], CONFERENCE_CONSENT, $now];
        if ($id !== false) {
            if (($editable[$data['requestKey']] ?? null) !== $id) throw new DomainException('This response cannot be edited in this session. Please contact HUManity for help.');
            $statement = $db->prepare('UPDATE conference_rsvps SET full_name=?,organisation=?,designation=?,email=?,phone=?,city_district=?,attendance=?,consent_version=?,updated_at=? WHERE id=?');
            $statement->execute([...$values, $id]);
        } else {
            $id = bin2hex(random_bytes(16));
            $statement = $db->prepare('INSERT INTO conference_rsvps (full_name,organisation,designation,email,phone,city_district,attendance,consent_version,updated_at,id,event_id,request_key,created_at) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)');
            $statement->execute([...$values, $id, $data['eventId'], $data['requestKey'], $now]);
        }
        $db->commit();
        return ['id'=>$id, 'reference'=>'HCCF27-' . strtoupper(substr($id, 0, 10)), 'attendance'=>$data['attendance']];
    } catch (Throwable $error) {
        if ($db->inTransaction()) $db->rollBack();
        if ($error instanceof PDOException && (string)$error->getCode() === '23000') {
            throw new DomainException('An RSVP already uses this email address. If you have replied before, please contact HUManity to update it.');
        }
        throw $error;
    }
}

function conferenceAdminRows(PDO $db): array {
    $rows = $db->query("SELECT id,full_name,organisation,designation,email,phone,city_district,attendance,event_id,invitation_confirmed,consent_version,created_at,updated_at FROM conference_rsvps ORDER BY created_at DESC")->fetchAll(PDO::FETCH_ASSOC);
    return array_map(fn($row)=>['id'=>$row['id'],'reference'=>'HCCF27-' . strtoupper(substr($row['id'],0,10))] + $row, $rows);
}

<?php
require 'db.php';
$u = current_user();
$me = $u['user_id'];
if (!$u['is_tutor'] && !in_array($action, ['subjects', 'add_subject'], true)) fail('Register as a tutor first', 403);

switch ($action) {
    case 'subjects':
        ok(['subjects' => rows('SELECT * FROM subjects ORDER BY subject_name')]);

    case 'add_subject':
        $sid = (int) need('subject_id');
        if (!row('SELECT 1 FROM subjects WHERE subject_id = ?', [$sid])) fail('Subject not found', 404);
        $conn->begin_transaction();
        run('INSERT IGNORE INTO tutor_subjects VALUES (?, ?)', [$me, $sid]);
        run('UPDATE users SET is_tutor = 1 WHERE user_id = ?', [$me]);
        $conn->commit();
        ok();

    case 'my_subjects':
        ok(['subjects' => rows('SELECT s.* FROM subjects s JOIN tutor_subjects t USING (subject_id)
                                WHERE t.tutor_id = ?', [$me])]);

    case 'rooms':
        ok(['rooms' => rows('SELECT * FROM rooms ORDER BY room_name')]);

    case 'sessions':
        ok(['sessions' => rows('SELECT s.slot_id, s.slot_date, s.start_time, s.end_time, sub.subject_name,
              rm.room_name, u.full_name AS student_name, u.email AS student_email
              FROM reservations r JOIN slots s USING (slot_id) JOIN subjects sub USING (subject_id)
              JOIN rooms rm USING (room_id) JOIN users u ON u.user_id = r.student_id
              WHERE s.tutor_id = ? ORDER BY s.slot_date, s.start_time', [$me])]);

    case 'create_slot':
    case 'update_slot':
        $id = $action === 'update_slot' ? (int) need('slot_id') : 0;
        $subject = (int) need('subject_id'); $room = (int) need('room_id');
        $date = need('slot_date'); $start = need('start_time'); $end = need('end_time');
        $from = DateTime::createFromFormat('!Y-m-d H:i', "$date $start");
        $to = DateTime::createFromFormat('!Y-m-d H:i', "$date $end");
        if (!$from || !$to || $from->format('Y-m-d H:i') !== "$date $start" || $to->format('Y-m-d H:i') !== "$date $end")
            fail('Use date YYYY-MM-DD and time HH:MM');
        if ($to <= $from || $from <= new DateTime()) fail('Choose a future time that ends after it starts');

        $conn->begin_transaction();
        row('SELECT user_id FROM users WHERE user_id = ? FOR UPDATE', [$me]);
        if ($id) {
            if (!row('SELECT 1 FROM slots WHERE slot_id = ? AND tutor_id = ? FOR UPDATE', [$id, $me])) fail('Slot not found', 404);
            if (row('SELECT 1 FROM reservations WHERE slot_id = ?', [$id])) fail('Students have reserved this slot', 409);
        }
        if (!row('SELECT room_id FROM rooms WHERE room_id = ? FOR UPDATE', [$room])) fail('Room not found', 404);
        if (!row('SELECT 1 FROM tutor_subjects WHERE tutor_id = ? AND subject_id = ?', [$me, $subject]))
            fail('You do not teach this subject', 403);
        if (row('SELECT 1 FROM slots WHERE (tutor_id = ? OR room_id = ?) AND slot_date = ?
                 AND start_time < ? AND end_time > ? AND slot_id <> ?', [$me, $room, $date, $end, $start, $id]))
            fail('The tutor or room is already booked at that time', 409);
        if (row('SELECT 1 FROM reservations r JOIN slots s USING (slot_id) WHERE r.student_id = ?
                 AND s.slot_date = ? AND s.start_time < ? AND s.end_time > ?', [$me, $date, $end, $start]))
            fail('You have a reservation at that time', 409);
        $values = [$subject, $room, $date, $start, $end];
        if ($id) run('UPDATE slots SET subject_id = ?, room_id = ?, slot_date = ?, start_time = ?, end_time = ?
                      WHERE slot_id = ?', [...$values, $id]);
        else run('INSERT INTO slots (subject_id, room_id, slot_date, start_time, end_time, tutor_id)
                  VALUES (?, ?, ?, ?, ?, ?)', [...$values, $me]);
        $conn->commit();
        ok();

    case 'my_slots':
        ok(['slots' => rows('SELECT s.*, sub.subject_name, rm.room_name,
              (SELECT COUNT(*) FROM reservations r WHERE r.slot_id = s.slot_id) AS reserved
              FROM slots s JOIN subjects sub USING (subject_id) JOIN rooms rm USING (room_id)
              WHERE s.tutor_id = ? ORDER BY s.slot_date, s.start_time', [$me])]);

    case 'delete_slot':
        $id = (int) need('slot_id');
        $conn->begin_transaction();
        if (!row('SELECT 1 FROM slots WHERE slot_id = ? AND tutor_id = ? FOR UPDATE', [$id, $me]))
            fail('Slot not found', 404);
        if (row('SELECT 1 FROM reservations WHERE slot_id = ?', [$id])) fail('Students have reserved this slot', 409);
        run('DELETE FROM slots WHERE slot_id = ?', [$id]);
        $conn->commit();
        ok();

    default:
        fail('Unknown action', 404);
}

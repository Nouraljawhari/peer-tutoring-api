<?php
require 'db.php';
$me = current_user()['user_id'];
$list = 'SELECT s.slot_id, s.slot_date, s.start_time, s.end_time, sub.subject_name, rm.room_name,
         u.full_name AS tutor_name,
         rm.capacity - (SELECT COUNT(*) FROM reservations x WHERE x.slot_id = s.slot_id) AS seats_left
         FROM slots s JOIN subjects sub USING (subject_id) JOIN rooms rm USING (room_id)
         JOIN users u ON u.user_id = s.tutor_id';

switch ($action) {
    case 'subjects':
        ok(['subjects' => rows('SELECT * FROM subjects ORDER BY subject_name')]);
    case 'rooms':
        ok(['rooms' => rows('SELECT * FROM rooms ORDER BY room_name')]);

    case 'slots':
        $subject = (int) input('subject_id');
        $where = 'TIMESTAMP(s.slot_date, s.start_time) > NOW() AND s.tutor_id <> ? AND (? = 0 OR s.subject_id = ?)';
        $p = [$me, $subject, $subject];
        foreach (['date_from' => 's.slot_date >= ?', 'date_to' => 's.slot_date <= ?',
                  'time_from' => 's.start_time >= ?', 'time_to' => 's.end_time <= ?'] as $key => $cond) {
            if (input($key) !== '') { $where .= " AND $cond"; $p[] = input($key); }
        }
        // hide full slots and slots that clash with my own schedule
        $where .= ' AND rm.capacity > (SELECT COUNT(*) FROM reservations c WHERE c.slot_id = s.slot_id)
            AND NOT EXISTS (SELECT 1 FROM reservations r JOIN slots b USING (slot_id) WHERE r.student_id = ?
                AND b.slot_date = s.slot_date AND b.start_time < s.end_time AND b.end_time > s.start_time)
            AND NOT EXISTS (SELECT 1 FROM slots m WHERE m.tutor_id = ?
                AND m.slot_date = s.slot_date AND m.start_time < s.end_time AND m.end_time > s.start_time)';
        array_push($p, $me, $me);
        ok(['slots' => rows("$list WHERE $where ORDER BY s.slot_date, s.start_time", $p)]);

    case 'my_reservations':
        ok(['reservations' => rows("$list JOIN reservations r ON r.slot_id = s.slot_id
              WHERE r.student_id = ? ORDER BY s.slot_date, s.start_time", [$me])]);

    case 'reserve':
        $id = (int) need('slot_id');
        $conn->begin_transaction();
        row('SELECT user_id FROM users WHERE user_id = ? FOR UPDATE', [$me]);
        $s = row('SELECT s.*, rm.capacity, TIMESTAMP(s.slot_date, s.start_time) > NOW() AS upcoming
                  FROM slots s JOIN rooms rm USING (room_id) WHERE s.slot_id = ? FOR UPDATE', [$id]);
        if (!$s || !$s['upcoming']) fail('Slot not available', 404);
        if ($s['tutor_id'] == $me) fail('You cannot reserve your own slot');
        if (row('SELECT COUNT(*) AS n FROM reservations WHERE slot_id = ?', [$id])['n'] >= $s['capacity'])
            fail('This slot is full', 409);
        $time = [$s['slot_date'], $s['end_time'], $s['start_time']];
        if (row('SELECT 1 FROM reservations r JOIN slots s USING (slot_id) WHERE r.student_id = ?
                 AND s.slot_date = ? AND s.start_time < ? AND s.end_time > ?', [$me, ...$time]) ||
            row('SELECT 1 FROM slots WHERE tutor_id = ? AND slot_date = ? AND start_time < ? AND end_time > ?',
                 [$me, ...$time])) fail('You are busy at that time', 409);
        run('INSERT INTO reservations (slot_id, student_id) VALUES (?, ?)', [$id, $me]);
        $conn->commit();
        ok();

    case 'cancel':
        $n = run('DELETE r FROM reservations r JOIN slots s USING (slot_id)
                  WHERE r.slot_id = ? AND r.student_id = ? AND TIMESTAMP(s.slot_date, s.start_time) > NOW()',
                  [(int) need('slot_id'), $me])->affected_rows;
        if (!$n) fail('No upcoming reservation found', 404);
        ok();

    default:
        fail('Unknown action', 404);
}

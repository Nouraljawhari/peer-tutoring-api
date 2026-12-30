<?php
require 'db.php';
if (current_user()['role'] !== 'admin') fail('Admins only', 403);

switch ($action) {
    case 'tutors':
        ok(['tutors' => rows('SELECT user_id, full_name, email FROM users WHERE is_tutor = 1 ORDER BY full_name'),
            'slots' => rows('SELECT s.*, sub.subject_name, rm.room_name FROM slots s
                JOIN subjects sub USING (subject_id) JOIN rooms rm USING (room_id)
                ORDER BY s.slot_date, s.start_time')]);
    case 'reservations':
        ok(['reservations' => rows('SELECT r.reservation_id, s.slot_date, s.start_time, s.end_time,
              sub.subject_name, rm.room_name, t.full_name AS tutor_name, u.full_name AS student_name
              FROM reservations r JOIN slots s USING (slot_id) JOIN subjects sub USING (subject_id)
              JOIN rooms rm USING (room_id) JOIN users t ON t.user_id = s.tutor_id
              JOIN users u ON u.user_id = r.student_id ORDER BY s.slot_date DESC, s.start_time DESC')]);
    case 'top_helpers':
        ok(['helpers' => rows('SELECT u.full_name, COUNT(*) AS students_helped FROM reservations r
              JOIN slots s USING (slot_id) JOIN users u ON u.user_id = s.tutor_id
              WHERE TIMESTAMP(s.slot_date, s.end_time) <= NOW()
              GROUP BY u.user_id, u.full_name ORDER BY students_helped DESC LIMIT 10')]);
    case 'users':
        ok(['users' => rows('SELECT user_id, full_name, email, role, is_tutor FROM users ORDER BY full_name')]);
    case 'add_subject':
        $name = need('subject_name');
        if (strlen($name) > 100) fail('Name is too long');
        run('INSERT INTO subjects (subject_name) VALUES (?)', [$name]);
        ok();
    case 'add_room':
        $name = need('room_name'); $cap = (int) need('capacity');
        if (strlen($name) > 50 || $cap < 1) fail('Invalid room');
        run('INSERT INTO rooms (room_name, capacity) VALUES (?, ?)', [$name, $cap]);
        ok();
    case 'assign_tutor':
        $uid = (int) need('user_id'); $sid = (int) need('subject_id');
        if (!row('SELECT 1 FROM users WHERE user_id = ?', [$uid]) ||
            !row('SELECT 1 FROM subjects WHERE subject_id = ?', [$sid])) fail('User or subject not found', 404);
        $conn->begin_transaction();
        run('INSERT IGNORE INTO tutor_subjects VALUES (?, ?)', [$uid, $sid]);
        run('UPDATE users SET is_tutor = 1 WHERE user_id = ?', [$uid]);
        $conn->commit();
        ok();
    default:
        fail('Unknown action', 404);
}

<?php
require 'db.php';

function send_email(string $to, string $code): bool {
    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 15,
        CURLOPT_HTTPHEADER => ['api-key: ' . getenv('BREVO_API_KEY'), 'Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode([
            'sender' => ['email' => getenv('MAIL_FROM'), 'name' => 'Peer Tutoring'],
            'to' => [['email' => $to]],
            'subject' => 'Your verification code',
            'textContent' => "Your code is $code. It expires in 10 minutes.",
        ]),
    ]);
    curl_exec($ch);
    return curl_getinfo($ch, CURLINFO_HTTP_CODE) === 201;
}

function check_captcha(): void {
    $id = need('captcha_id');
    $c = row('SELECT answer_hash FROM captchas WHERE captcha_id = ? AND expires_at > NOW()', [$id]);
    $used = run('DELETE FROM captchas WHERE captcha_id = ?', [$id])->affected_rows;
    if (!$c || !$used || !password_verify(need('answer'), $c['answer_hash'])) fail('Wrong or expired CAPTCHA');
}

switch ($action) {
    case 'captcha':
        $a = random_int(1, 20); $b = random_int(1, 20);
        $id = bin2hex(random_bytes(16));
        run('DELETE FROM captchas WHERE expires_at < NOW()');
        run('INSERT INTO captchas VALUES (?, ?, NOW() + INTERVAL 5 MINUTE)',
            [$id, password_hash((string) ($a + $b), PASSWORD_DEFAULT)]);
        ok(['captcha_id' => $id, 'question' => "What is $a + $b?"]);

    case 'send_code':
        $email = strtolower(need('email'));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 100) fail('Invalid email');
        check_captcha();
        if (row('SELECT 1 FROM users WHERE email = ?', [$email])) fail('Email already registered', 409);
        $code = (string) random_int(100000, 999999);
        run('REPLACE INTO email_verifications VALUES (?, ?, NOW() + INTERVAL 10 MINUTE, 0)',
            [$email, password_hash($code, PASSWORD_DEFAULT)]);
        if (!send_email($email, $code)) fail('Could not send the email', 502);
        ok();

    case 'register':
        $email = strtolower(need('email'));
        $name = need('full_name');
        $pass = need('password');
        if (strlen($name) > 100) fail('Name is too long');
        if (strlen($pass) < 8 || strlen($pass) > 72) fail('Password must be 8 to 72 characters');
        $tried = run('UPDATE email_verifications SET attempts = attempts + 1
                      WHERE email = ? AND attempts < 5 AND expires_at > NOW()', [$email])->affected_rows;
        if (!$tried) fail('Code expired, request a new one');
        $v = row('SELECT code_hash FROM email_verifications WHERE email = ?', [$email]);
        if (!password_verify(need('code'), $v['code_hash'])) fail('Wrong code');
        run('INSERT INTO users (full_name, email, password) VALUES (?, ?, ?)',
            [$name, $email, password_hash($pass, PASSWORD_DEFAULT)]);
        run('DELETE FROM email_verifications WHERE email = ?', [$email]);
        ok();

    case 'login':
        check_captcha();
        $u = row('SELECT * FROM users WHERE email = ?', [strtolower(need('email'))]);
        if (!$u || !password_verify(need('password'), $u['password'])) fail('Wrong email or password', 401);
        $token = bin2hex(random_bytes(32));
        run('UPDATE users SET token = ?, token_expiry = NOW() + INTERVAL 24 HOUR WHERE user_id = ?',
            [hash('sha256', $token), $u['user_id']]);
        ok(['token' => $token, 'full_name' => $u['full_name'], 'role' => $u['role'], 'is_tutor' => (int) $u['is_tutor']]);

    case 'logout':
        $u = current_user();
        run('UPDATE users SET token = NULL, token_expiry = NULL WHERE user_id = ?', [$u['user_id']]);
        ok();

    default:
        fail('Unknown action', 404);
}

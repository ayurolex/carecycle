<?php
/**
 * CareCycle – One-Click Database Setup & Seeder
 */
require_once __DIR__ . '/config.php';

$messages = [];
$error = null;

try {
    $pdoRoot = new PDO(
        sprintf('mysql:host=%s;port=%s;charset=%s', DB_HOST, DB_PORT, DB_CHARSET),
        DB_USER,
        DB_PASS,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $sql = file_get_contents(__DIR__ . '/database.sql');
    $statements = array_filter(array_map('trim', explode(';', $sql)));
    foreach ($statements as $stmt) {
        if ($stmt !== '') {
            $pdoRoot->exec($stmt);
        }
    }
    $messages[] = 'Database `carecycle` and all 8 tables created/verified.';

    $pdo = getCareCycleDB();
    $cnt = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($cnt === 0) {
        $seedUsers = [
            ['admin', 'Alex Morgan', 'admin@carecycle.local', '+91 98100 10001', 'admin123', 'admin', 0, null],
            ['staff', 'Dr. Priya Nair', 'staff@carecycle.local', '+91 98220 44110', 'staff123', 'staff', 0, null],
            ['driver', 'Suresh Patil', 'driver@carecycle.local', '+91 97650 33112', 'driver123', 'driver', 0, 'KA-01-BM-204'],
        ];
        $ins = $pdo->prepare(
            'INSERT INTO users (username, full_name, email, phone, password_hash, role, site_index, vehicle_no, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, "active")'
        );
        foreach ($seedUsers as $u) {
            $ins->execute([
                $u[0],
                $u[1],
                $u[2],
                $u[3],
                password_hash($u[4], PASSWORD_BCRYPT),
                $u[5],
                $u[6],
                $u[7],
            ]);
        }
        $messages[] = 'Seeded default demo users: admin / admin123, staff / staff123, driver / driver123.';
    } else {
        $messages[] = "Users table already contains {$cnt} account(s).";
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>CareCycle Setup</title>
<style>
body{margin:0;font-family:"Plus Jakarta Sans",system-ui,sans-serif;background:#f2f6f5;color:#0f2420;display:grid;place-items:center;min-height:100vh;padding:24px}
.box{max-width:540px;width:100%;background:#fff;border:1px solid #e4ebe9;border-radius:16px;padding:28px;box-shadow:0 12px 30px rgba(12,42,40,.08)}
h1{margin:0 0 8px;font-size:24px}p{color:#6a7f7a;font-size:14px}
ul{padding-left:20px;line-height:1.7}
.btn{display:inline-block;margin-top:14px;background:#0f766e;color:#fff;text-decoration:none;padding:12px 20px;border-radius:10px;font-weight:600}
.err{background:#fff1e8;color:#c2410c;padding:12px;border-radius:10px;font-size:14px}
</style>
</head>
<body>
<div class="box">
  <h1>CareCycle Database Setup</h1>
  <?php if ($error): ?>
    <div class="err">Setup error: <?= htmlspecialchars($error) ?></div>
  <?php else: ?>
    <p>MySQL installation is ready.</p>
    <ul>
      <?php foreach ($messages as $m): ?>
        <li><?= htmlspecialchars($m) ?></li>
      <?php endforeach; ?>
    </ul>
    <a class="btn" href="index.html">Launch CareCycle &rarr;</a>
  <?php endif; ?>
</div>
</body>
</html>

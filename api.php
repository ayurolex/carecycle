<?php
/**
 * CareCycle – PHP 8 REST API (PDO + Sessions + bcrypt)
 */
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Lax',
]);

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/config.php';

function jsonOut(array $data, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function ensureSchemaAndSeedUsers(PDO $pdo): void
{
    $cnt = (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
    if ($cnt === 0) {
        $u = [
            ['admin', 'Alex Morgan', 'admin@carecycle.local', '+91 98100 10001', 'admin123', 'admin', 0, null],
            ['staff', 'Dr. Priya Nair', 'staff@carecycle.local', '+91 98220 44110', 'staff123', 'staff', 0, null],
            ['driver', 'Suresh Patil', 'driver@carecycle.local', '+91 97650 33112', 'driver123', 'driver', 0, 'KA-01-BM-204'],
        ];
        $ins = $pdo->prepare(
            'INSERT INTO users (username, full_name, email, phone, password_hash, role, site_index, vehicle_no, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, "active")'
        );
        foreach ($u as $row) {
            $ins->execute([
                $row[0],
                $row[1],
                $row[2],
                $row[3],
                password_hash($row[4], PASSWORD_BCRYPT),
                $row[5],
                $row[6],
                $row[7],
            ]);
        }
    }
}

function logActivityDB(PDO $pdo, string $actor, ?string $role, string $action, string $details): void
{
    try {
        $stmt = $pdo->prepare('INSERT INTO activity (actor, role, action, details) VALUES (?, ?, ?, ?)');
        $stmt->execute([$actor, $role, $action, $details]);
    } catch (Throwable $e) {
        // Non-blocking audit log
    }
}

try {
    $pdo = getCareCycleDB();
    ensureSchemaAndSeedUsers($pdo);
} catch (Throwable $e) {
    jsonOut(['ok' => false, 'error' => 'Database unavailable. Run setup.php first: ' . $e->getMessage()], 500);
}

$action = $_GET['action'] ?? '';
$raw = file_get_contents('php://input');
$body = $raw ? json_decode($raw, true) : [];
if (!is_array($body)) {
    $body = [];
}

$currentUser = $_SESSION['cc_user'] ?? null;

if ($action === 'session') {
    jsonOut(['ok' => true, 'user' => $currentUser]);
}

if ($action === 'login') {
    $loginId = trim((string)($body['username'] ?? ''));
    $password = (string)($body['password'] ?? '');

    if ($loginId === '' || $password === '') {
        jsonOut(['ok' => false, 'error' => 'Enter username / demo email and password.'], 400);
    }

    $stmt = $pdo->prepare('SELECT * FROM users WHERE (username = ? OR email = ?) AND status = "active" LIMIT 1');
    $stmt->execute([$loginId, $loginId]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        jsonOut(['ok' => false, 'error' => 'Invalid credentials. Try admin/admin123, staff/staff123, or driver/driver123.'], 401);
    }

    session_regenerate_id(true);
    unset($user['password_hash']);
    $_SESSION['cc_user'] = $user;
    logActivityDB($pdo, $user['full_name'], $user['role'], 'User Login', "Signed in as {$user['username']} ({$user['role']}).");
    jsonOut(['ok' => true, 'user' => $user]);
}

if ($action === 'register') {
    $username  = trim((string)($body['username'] ?? ''));
    $fullName  = trim((string)($body['full_name'] ?? ''));
    $email     = trim((string)($body['email'] ?? ''));
    $phone     = trim((string)($body['phone'] ?? ''));
    $password  = (string)($body['password'] ?? '');
    $role      = trim((string)($body['role'] ?? 'staff'));
    $siteIdx   = (int)($body['site_index'] ?? 0);
    $vehicleNo = trim((string)($body['vehicle_no'] ?? ''));

    if ($username === '' && $email !== '') {
        $username = $email;
    }
    if ($fullName === '' || $username === '' || strlen($password) < 4) {
        jsonOut(['ok' => false, 'error' => 'Full name, demo email/username, and password (4+ chars) are required.'], 400);
    }
    if (!in_array($role, ['admin', 'staff', 'driver'], true)) {
        $role = 'staff';
    }

    $chk = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $chk->execute([$username]);
    if ($chk->fetch()) {
        jsonOut(['ok' => false, 'error' => 'That username / demo email is already registered.'], 409);
    }

    $ins = $pdo->prepare(
        'INSERT INTO users (username, full_name, email, phone, password_hash, role, site_index, vehicle_no, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, "active")'
    );
    $ins->execute([
        $username,
        $fullName,
        $email ?: $username,
        $phone ?: null,
        password_hash($password, PASSWORD_BCRYPT),
        $role,
        $siteIdx,
        $role === 'driver' ? ($vehicleNo ?: 'KA-01-BM-NEW') : null,
    ]);

    $newId = (int)$pdo->lastInsertId();
    $stmtU = $pdo->prepare('SELECT id, username, full_name, email, phone, role, site_index, vehicle_no, status, created_at FROM users WHERE id = ?');
    $stmtU->execute([$newId]);
    $newUser = $stmtU->fetch();

    session_regenerate_id(true);
    $_SESSION['cc_user'] = $newUser;
    logActivityDB($pdo, $fullName, $role, 'Account Created', "Registered new {$role} account ({$username}).");
    jsonOut(['ok' => true, 'user' => $newUser]);
}

if ($action === 'logout') {
    if ($currentUser) {
        logActivityDB($pdo, $currentUser['full_name'], $currentUser['role'], 'User Logout', "Signed out ({$currentUser['username']}).");
    }
    $_SESSION = [];
    session_destroy();
    jsonOut(['ok' => true]);
}

// All endpoints below require authentication
if (!$currentUser) {
    jsonOut(['ok' => false, 'error' => 'Authentication required.'], 401);
}

if ($action === 'load') {
    $stmt = $pdo->prepare('SELECT state_json FROM app_state WHERE state_key = "carecycle_main" LIMIT 1');
    $stmt->execute();
    $row = $stmt->fetch();
    $state = $row ? json_decode($row['state_json'], true) : null;

    $users = [];
    if ($currentUser['role'] === 'admin') {
        $users = $pdo->query('SELECT id, username, full_name, email, phone, role, site_index, vehicle_no, status, created_at FROM users ORDER BY id ASC')->fetchAll();
    }

    $actRows = $pdo->query('SELECT actor, role, action, details, created_at FROM activity ORDER BY id DESC LIMIT 30')->fetchAll();
    jsonOut(['ok' => true, 'state' => $state, 'users' => $users, 'activity' => $actRows]);
}

if ($action === 'save') {
    if (empty($body['state'])) {
        jsonOut(['ok' => false, 'error' => 'Missing state payload.'], 400);
    }

    $stateJson = json_encode($body['state'], JSON_UNESCAPED_UNICODE);
    $up = $pdo->prepare(
        'INSERT INTO app_state (state_key, state_json) VALUES ("carecycle_main", ?)
         ON DUPLICATE KEY UPDATE state_json = VALUES(state_json)'
    );
    $up->execute([$stateJson]);

    // Also mirror core entities into normalized MySQL tables for phpMyAdmin visibility
    $st = $body['state'];
    try {
        if (!empty($st['SITES']) && is_array($st['SITES'])) {
            $pdo->exec('TRUNCATE TABLE sites');
            $insS = $pdo->prepare('INSERT INTO sites (name, x, y, ok_count, total_count) VALUES (?, ?, ?, ?, ?)');
            foreach ($st['SITES'] as $site) {
                $insS->execute([$site['n'] ?? 'Site', (int)($site['x'] ?? 50), (int)($site['y'] ?? 50), (int)($site['ok'] ?? 0), (int)($site['t'] ?? 0)]);
            }
        }
        if (!empty($st['bins']) && is_array($st['bins'])) {
            $insB = $pdo->prepare(
                'INSERT INTO bins (id, site_index, stream_key, fill_level, fill_rate, is_online)
                 VALUES (?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE site_index=VALUES(site_index), stream_key=VALUES(stream_key), fill_level=VALUES(fill_level), is_online=VALUES(is_online)'
            );
            foreach ($st['bins'] as $b) {
                $insB->execute([$b['id'], (int)$b['s'], $b['k'], round((float)$b['f'], 2), round((float)$b['r'], 2), !empty($b['on']) ? 1 : 0]);
            }
        }
        if (!empty($st['S']['log']) && is_array($st['S']['log'])) {
            $insR = $pdo->prepare(
                'INSERT INTO records (id, site_index, stream_key, weight_kg, department, notes, image_data, stored_hours, is_done, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE is_done=VALUES(is_done), weight_kg=VALUES(weight_kg)'
            );
            foreach (array_slice($st['S']['log'], 0, 50) as $r) {
                $insR->execute([
                    $r['id'],
                    (int)($r['s'] ?? 0),
                    $r['k'] ?? 'inf',
                    (float)($r['kg'] ?? 0),
                    $r['dept'] ?? 'General Ward',
                    $r['notes'] ?? null,
                    $r['img'] ?? null,
                    (float)($r['h'] ?? 0),
                    !empty($r['done']) ? 1 : 0,
                    $r['by'] ?? $currentUser['full_name'],
                ]);
            }
        }
        if (!empty($st['S']['pk']) && is_array($st['S']['pk'])) {
            $insP = $pdo->prepare(
                'INSERT INTO pickups (id, site_index, stream_key, pickup_date, time_slot, priority, estimated_kg, collected_kg, status, driver_name, vehicle_no, manifest_no, certificate_no, notes)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE status=VALUES(status), collected_kg=VALUES(collected_kg), driver_name=VALUES(driver_name), vehicle_no=VALUES(vehicle_no), manifest_no=VALUES(manifest_no), certificate_no=VALUES(certificate_no)'
            );
            foreach (array_slice($st['S']['pk'], 0, 50) as $p) {
                $insP->execute([
                    $p['id'],
                    (int)($p['s'] ?? 0),
                    $p['k'] ?? 'inf',
                    $p['d'] ?? date('Y-m-d'),
                    $p['slot'] ?? '10:00 AM - 12:00 PM',
                    $p['pri'] ?? 'Normal',
                    (float)($p['kg'] ?? 15),
                    isset($p['ckg']) ? (float)$p['ckg'] : null,
                    $p['st'] ?? 'Pending',
                    $p['drv'] ?? null,
                    $p['veh'] ?? null,
                    $p['mnf'] ?? null,
                    $p['cert'] ?? null,
                    $p['notes'] ?? null,
                ]);
            }
        }
        if (!empty($st['S']['inc']) && is_array($st['S']['inc'])) {
            $insI = $pdo->prepare(
                'INSERT INTO incidents (id, site_index, title, severity, description, status, reported_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE status=VALUES(status)'
            );
            foreach (array_slice($st['S']['inc'], 0, 30) as $inc) {
                $insI->execute([
                    $inc['id'],
                    (int)($inc['s'] ?? 0),
                    $inc['title'] ?? 'Incident',
                    $inc['sev'] ?? 'Medium',
                    $inc['desc'] ?? '',
                    $inc['st'] ?? 'Open',
                    $inc['by'] ?? $currentUser['full_name'],
                ]);
            }
        }
    } catch (Throwable $e) {
        // Primary state_json already persisted
    }

    if (!empty($body['logEvent'])) {
        logActivityDB($pdo, $currentUser['full_name'], $currentUser['role'], $body['logEvent']['action'] ?? 'Update', $body['logEvent']['details'] ?? '');
    }

    jsonOut(['ok' => true]);
}

if ($action === 'users_list') {
    if ($currentUser['role'] !== 'admin') {
        jsonOut(['ok' => false, 'error' => 'Admin access required.'], 403);
    }
    $users = $pdo->query('SELECT id, username, full_name, email, phone, role, site_index, vehicle_no, status, created_at FROM users ORDER BY id ASC')->fetchAll();
    jsonOut(['ok' => true, 'users' => $users]);
}

if ($action === 'user_create') {
    if ($currentUser['role'] !== 'admin') {
        jsonOut(['ok' => false, 'error' => 'Admin access required.'], 403);
    }
    $username  = trim((string)($body['username'] ?? ''));
    $fullName  = trim((string)($body['full_name'] ?? ''));
    $email     = trim((string)($body['email'] ?? ''));
    $phone     = trim((string)($body['phone'] ?? ''));
    $password  = (string)($body['password'] ?? '');
    $role      = trim((string)($body['role'] ?? 'staff'));
    $siteIdx   = (int)($body['site_index'] ?? 0);
    $vehicleNo = trim((string)($body['vehicle_no'] ?? ''));

    if ($username === '' || $fullName === '' || strlen($password) < 4) {
        jsonOut(['ok' => false, 'error' => 'Username/demo email, full name, and password (4+ chars) are required.'], 400);
    }
    if (!in_array($role, ['admin', 'staff', 'driver'], true)) {
        $role = 'staff';
    }
    $chk = $pdo->prepare('SELECT id FROM users WHERE username = ? LIMIT 1');
    $chk->execute([$username]);
    if ($chk->fetch()) {
        jsonOut(['ok' => false, 'error' => 'Username / email already exists.'], 409);
    }

    $ins = $pdo->prepare(
        'INSERT INTO users (username, full_name, email, phone, password_hash, role, site_index, vehicle_no, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, "active")'
    );
    $ins->execute([$username, $fullName, $email ?: $username, $phone ?: null, password_hash($password, PASSWORD_BCRYPT), $role, $siteIdx, $vehicleNo ?: null]);
    logActivityDB($pdo, $currentUser['full_name'], $currentUser['role'], 'User Created', "Admin created {$role} user {$username}.");

    $users = $pdo->query('SELECT id, username, full_name, email, phone, role, site_index, vehicle_no, status, created_at FROM users ORDER BY id ASC')->fetchAll();
    jsonOut(['ok' => true, 'users' => $users]);
}

if ($action === 'user_reset_password') {
    $targetId = (int)($body['id'] ?? $currentUser['id']);
    $newPw    = (string)($body['password'] ?? '');
    if ($targetId !== (int)$currentUser['id'] && $currentUser['role'] !== 'admin') {
        jsonOut(['ok' => false, 'error' => 'Unauthorized.'], 403);
    }
    if (strlen($newPw) < 4) {
        jsonOut(['ok' => false, 'error' => 'Password must be at least 4 characters.'], 400);
    }
    $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
    $upd->execute([password_hash($newPw, PASSWORD_BCRYPT), $targetId]);
    logActivityDB($pdo, $currentUser['full_name'], $currentUser['role'], 'Password Reset', "Updated password for user ID #{$targetId}.");
    jsonOut(['ok' => true]);
}

if ($action === 'user_delete') {
    if ($currentUser['role'] !== 'admin') {
        jsonOut(['ok' => false, 'error' => 'Admin access required.'], 403);
    }
    $targetId = (int)($body['id'] ?? 0);
    if ($targetId === (int)$currentUser['id']) {
        jsonOut(['ok' => false, 'error' => 'Cannot delete your own active account.'], 400);
    }
    $del = $pdo->prepare('DELETE FROM users WHERE id = ?');
    $del->execute([$targetId]);
    logActivityDB($pdo, $currentUser['full_name'], $currentUser['role'], 'User Deleted', "Removed user ID #{$targetId}.");
    $users = $pdo->query('SELECT id, username, full_name, email, phone, role, site_index, vehicle_no, status, created_at FROM users ORDER BY id ASC')->fetchAll();
    jsonOut(['ok' => true, 'users' => $users]);
}

if ($action === 'update_profile') {
    $fullName  = trim((string)($body['full_name'] ?? ''));
    $email     = trim((string)($body['email'] ?? ''));
    $phone     = trim((string)($body['phone'] ?? ''));
    $vehicleNo = trim((string)($body['vehicle_no'] ?? ''));
    if ($fullName === '') {
        jsonOut(['ok' => false, 'error' => 'Full name cannot be empty.'], 400);
    }
    $upd = $pdo->prepare('UPDATE users SET full_name = ?, email = ?, phone = ?, vehicle_no = ? WHERE id = ?');
    $upd->execute([$fullName, $email ?: null, $phone ?: null, $vehicleNo ?: null, $currentUser['id']]);
    $stmtU = $pdo->prepare('SELECT id, username, full_name, email, phone, role, site_index, vehicle_no, status, created_at FROM users WHERE id = ?');
    $stmtU->execute([$currentUser['id']]);
    $_SESSION['cc_user'] = $stmtU->fetch();
    logActivityDB($pdo, $fullName, $currentUser['role'], 'Profile Updated', 'Updated personal profile details.');
    jsonOut(['ok' => true, 'user' => $_SESSION['cc_user']]);
}

jsonOut(['ok' => false, 'error' => 'Unknown API action.'], 404);

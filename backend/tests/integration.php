<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/database.php';

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "Run this integration test from the command line only.\n");
    exit(2);
}
if (getenv('RUN_CSCI410_INTEGRATION_TESTS') !== '1') {
    fwrite(STDERR, "Set RUN_CSCI410_INTEGRATION_TESTS=1 to confirm this test run.\n");
    exit(2);
}
$databaseName = (string)envValue('DB_NAME', '');
if (stripos($databaseName, 'test') === false) {
    fwrite(STDERR, "Refusing to run: DB_NAME must identify a disposable test database.\n");
    exit(2);
}
if (!function_exists('curl_multi_init')) {
    fwrite(STDERR, "The PHP cURL extension with curl_multi support is required.\n");
    exit(2);
}

$baseUrl = rtrim((string)getenv('TEST_API_BASE_URL'), '/');
if ($baseUrl === '') {
    fwrite(STDERR, "Set TEST_API_BASE_URL to the running test API base URL.\n");
    exit(2);
}

function apiRequest(
    string $baseUrl,
    string $method,
    string $path,
    ?string $token = null,
    ?array $body = null
): array {
    $headers = ['Content-Type: application/json'];
    if ($token !== null) $headers[] = 'Authorization: Bearer ' . $token;
    $options = [
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $body === null ? '' : json_encode($body),
            'ignore_errors' => true,
            'timeout' => 20,
        ],
    ];
    $response = @file_get_contents(
        $baseUrl . '/' . ltrim($path, '/'),
        false,
        stream_context_create($options)
    );
    $status = 0;
    foreach ($http_response_header ?? [] as $header) {
        if (preg_match('/^HTTP\/\S+\s+(\d{3})/', $header, $matches)) {
            $status = (int)$matches[1];
        }
    }
    return [
        'status' => $status,
        'json' => is_string($response) ? json_decode($response, true) : null,
    ];
}

function concurrentReservations(string $baseUrl, array $requests): array {
    $multi = curl_multi_init();
    $handles = [];
    foreach ($requests as $request) {
        $handle = curl_init($baseUrl . '/reservations/create.php');
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Authorization: Bearer ' . $request['token'],
            ],
            CURLOPT_POSTFIELDS => json_encode(['slot_id' => $request['slot_id']]),
            CURLOPT_TIMEOUT => 20,
        ]);
        curl_multi_add_handle($multi, $handle);
        $handles[] = $handle;
    }
    do {
        $result = curl_multi_exec($multi, $running);
        if ($result !== CURLM_OK) {
            throw new RuntimeException('cURL multi request failed.');
        }
        if ($running > 0 && curl_multi_select($multi, 1.0) === -1) {
            usleep(1000);
        }
    } while ($running > 0);

    $responses = [];
    foreach ($handles as $handle) {
        $responses[] = [
            'status' => (int)curl_getinfo($handle, CURLINFO_RESPONSE_CODE),
            'json' => json_decode((string)curl_multi_getcontent($handle), true),
        ];
        curl_multi_remove_handle($multi, $handle);
        curl_close($handle);
    }
    curl_multi_close($multi);
    return $responses;
}

function assertStatus(array $response, int $expected, string $test): void {
    if ($response['status'] !== $expected) {
        $detail = json_encode($response['json']);
        throw new RuntimeException(
            "$test: expected HTTP $expected, got {$response['status']} ($detail)"
        );
    }
    echo "PASS: $test\n";
}

function createTestSlot(
    string $baseUrl,
    string $token,
    int $subjectId,
    int $roomId,
    string $date,
    string $start,
    string $end,
    string $testName,
    int $expectedStatus
): ?int {
    $response = apiRequest($baseUrl, 'POST', 'slots/create.php', $token, [
        'subject_id' => $subjectId,
        'room_id' => $roomId,
        'slot_date' => $date,
        'start_time' => $start,
        'end_time' => $end,
    ]);
    assertStatus($response, $expectedStatus, $testName);
    return $expectedStatus === 201
        ? (int)$response['json']['slot_id']
        : null;
}

$pdo = database();
$testUserIds = [];
$roomIds = [];
$tokens = [];
$passed = false;

try {
    $suffix = bin2hex(random_bytes(6));
    $users = [
        'student_one' => ['Student One', 'student'],
        'student_two' => ['Student Two', 'student'],
        'student_three' => ['Student Three', 'student'],
        'tutor_one' => ['Tutor One', 'tutor'],
        'tutor_two' => ['Tutor Two', 'tutor'],
        'admin' => ['Test Admin', 'admin'],
    ];
    $insertUser = $pdo->prepare(
        'INSERT INTO users(full_name,email,password_hash,role,is_verified,is_active)
         VALUES(?,?,?,?,1,1)'
    );
    $insertSession = $pdo->prepare(
        'INSERT INTO session_tokens(user_id,token_hash,expires_at)
         VALUES(?,?,DATE_ADD(NOW(),INTERVAL 1 HOUR))'
    );
    foreach ($users as $key => [$name, $role]) {
        $email = "$suffix-$key@example.invalid";
        $insertUser->execute([
            $name,
            $email,
            password_hash(bin2hex(random_bytes(20)), PASSWORD_DEFAULT),
            $role,
        ]);
        $userId = (int)$pdo->lastInsertId();
        $testUserIds[] = $userId;
        $tokens[$key] = bin2hex(random_bytes(32));
        $insertSession->execute([
            $userId,
            hash('sha256', $tokens[$key]),
        ]);
        $users[$key] = ['id' => $userId, 'role' => $role];
    }
    $insertRole = $pdo->prepare('INSERT INTO user_roles(user_id,role) VALUES(?,?)');
    foreach ($users as $key => $user) {
        $insertRole->execute([$user['id'], 'student']);
        if ($key === 'tutor_two') {
            $insertRole->execute([$user['id'], 'tutor']);
        } elseif ($key === 'admin') {
            $insertRole->execute([$user['id'], 'admin']);
        }
    }

    $insertProfile = $pdo->prepare(
        "INSERT INTO tutor_profiles(user_id,bio,approval_status)
         VALUES(?,?,?)"
    );
    $subjectId = (int)$pdo->query('SELECT id FROM subjects ORDER BY id LIMIT 1')
        ->fetchColumn();
    if ($subjectId < 1) throw new RuntimeException('Seed at least one subject first.');
    $insertTutorSubject = $pdo->prepare(
        'INSERT INTO tutor_subjects(tutor_user_id,subject_id) VALUES(?,?)'
    );
    foreach (['tutor_one', 'tutor_two'] as $key) {
        $insertProfile->execute([
            $users[$key]['id'],
            'Integration test tutor',
            $key === 'tutor_one' ? 'pending' : 'approved',
        ]);
        $insertTutorSubject->execute([$users[$key]['id'], $subjectId]);
    }

    $insertRoom = $pdo->prepare(
        'INSERT INTO rooms(name,capacity,is_active) VALUES(?,?,1)'
    );
    $roomCapacities = [1, 1, 2, 2];
    foreach ($roomCapacities as $index => $capacity) {
        $insertRoom->execute(["CSCI410-$suffix-R" . ($index + 1), $capacity]);
        $roomIds[] = (int)$pdo->lastInsertId();
    }

    assertStatus(
        apiRequest($baseUrl, 'GET', 'students/profile.php'),
        401,
        'reject requests without a session'
    );
    assertStatus(
        apiRequest($baseUrl, 'GET', 'students/profile.php', $tokens['student_one']),
        200,
        'accept a valid authenticated session'
    );
    foreach ([
        'student_one' => ['student'],
        'tutor_two' => ['student', 'tutor'],
        'admin' => ['student', 'admin'],
    ] as $key => $expectedRoles) {
        $profile = apiRequest($baseUrl, 'GET', 'students/profile.php', $tokens[$key]);
        assertStatus($profile, 200, "$key can access student profile");
        $actualRoles = $profile['json']['user']['roles'] ?? [];
        sort($actualRoles);
        $sortedExpectedRoles = $expectedRoles;
        sort($sortedExpectedRoles);
        if ($actualRoles !== $sortedExpectedRoles) {
            throw new RuntimeException("$key profile returned an incorrect roles array.");
        }
        echo "PASS: $key profile returns complete roles array\n";
    }
    assertStatus(
        apiRequest(
            $baseUrl,
            'POST',
            'reservations/create.php',
            $tokens['tutor_two'],
            ['slot_id' => 0]
        ),
        422,
        'allow Student+Tutor to reach student reservation validation'
    );
    assertStatus(
        apiRequest($baseUrl, 'GET', 'admin/users.php', $tokens['student_one']),
        403,
        'deny student access to admin endpoints'
    );
    assertStatus(
        apiRequest($baseUrl, 'GET', 'admin/users.php', $tokens['admin']),
        200,
        'allow administrator access to admin endpoints'
    );
    assertStatus(
        apiRequest(
            $baseUrl,
            'POST',
            'admin/tutor_permissions.php',
            $tokens['student_one'],
            ['user_id' => $users['tutor_one']['id'], 'approval_status' => 'approved']
        ),
        403,
        'deny students tutor approval permissions'
    );
    assertStatus(
        apiRequest(
            $baseUrl,
            'POST',
            'admin/tutor_permissions.php',
            $tokens['admin'],
            ['user_id' => $users['admin']['id'], 'approval_status' => 'approved']
        ),
        403,
        'deny administrators approval of their own tutor request'
    );
    $adminProfile = apiRequest(
        $baseUrl,
        'GET',
        'students/profile.php',
        $tokens['admin']
    );
    assertStatus($adminProfile, 200, 'admin remains authenticated after rejected self-approval');
    $adminProfileRoles = $adminProfile['json']['user']['roles'] ?? [];
    sort($adminProfileRoles);
    if ($adminProfileRoles !== ['admin', 'student']) {
        throw new RuntimeException('Rejected self-approval changed administrator roles.');
    }
    echo "PASS: self-approval rejection does not assign Tutor\n";
    assertStatus(
        apiRequest(
            $baseUrl,
            'POST',
            'admin/tutor_permissions.php',
            $tokens['admin'],
            ['user_id' => $users['tutor_one']['id'], 'approval_status' => 'approved']
        ),
        200,
        'allow admin to approve tutor request'
    );
    $roleCheck = $pdo->prepare(
        "SELECT GROUP_CONCAT(role ORDER BY role)
         FROM user_roles WHERE user_id=?"
    );
    $roleCheck->execute([$users['tutor_one']['id']]);
    $assignedRoles = explode(',', (string)$roleCheck->fetchColumn());
    if (!in_array('student', $assignedRoles, true) ||
        !in_array('tutor', $assignedRoles, true)) {
        throw new RuntimeException('Tutor approval did not preserve Student membership.');
    }
    echo "PASS: tutor approval grants Tutor while preserving Student\n";

    $adminRoles = $pdo->prepare('SELECT COUNT(*) FROM user_roles WHERE user_id=? AND role IN (?,?)');
    $adminRoles->execute([$users['admin']['id'], 'student', 'admin']);
    if ((int)$adminRoles->fetchColumn() !== 2) {
        throw new RuntimeException('Admin fixture must retain Student and Admin memberships.');
    }
    echo "PASS: student plus admin role memberships\n";

    $dateOne = date('Y-m-d', strtotime('+3 days'));
    $dateTwo = date('Y-m-d', strtotime('+4 days'));
    $slotOne = createTestSlot(
        $baseUrl,
        $tokens['tutor_one'],
        $subjectId,
        $roomIds[0],
        $dateOne,
        '10:00',
        '11:00',
        'create an available tutor slot',
        201
    );
    createTestSlot(
        $baseUrl,
        $tokens['tutor_two'],
        $subjectId,
        $roomIds[0],
        $dateOne,
        '10:30',
        '11:30',
        'reject an overlapping room booking',
        409
    );
    createTestSlot(
        $baseUrl,
        $tokens['tutor_one'],
        $subjectId,
        $roomIds[1],
        $dateOne,
        '10:30',
        '11:30',
        'reject overlapping tutor availability',
        409
    );
    $slotTwo = createTestSlot(
        $baseUrl,
        $tokens['tutor_two'],
        $subjectId,
        $roomIds[1],
        $dateOne,
        '10:00',
        '11:00',
        'create a second tutor slot in a different room',
        201
    );
    $slotThree = createTestSlot(
        $baseUrl,
        $tokens['tutor_one'],
        $subjectId,
        $roomIds[2],
        $dateTwo,
        '10:00',
        '11:00',
        'create first slot for concurrent reservation test',
        201
    );
    $slotFour = createTestSlot(
        $baseUrl,
        $tokens['tutor_two'],
        $subjectId,
        $roomIds[3],
        $dateTwo,
        '10:00',
        '11:00',
        'create second slot for concurrent reservation test',
        201
    );
    $slotFive = createTestSlot(
        $baseUrl,
        $tokens['tutor_one'],
        $subjectId,
        $roomIds[2],
        date('Y-m-d', strtotime('+5 days')),
        '10:30',
        '11:30',
        'create slot for preferred-time filtering',
        201
    );
    $timeSearch = apiRequest(
        $baseUrl,
        'GET',
        'slots/search.php?time=10%3A30',
        $tokens['student_one']
    );
    assertStatus($timeSearch, 200, 'search slots by preferred start time');
    $timeSearchSlots = $timeSearch['json']['slots'] ?? null;
    if (!is_array($timeSearchSlots)) {
        throw new RuntimeException('Preferred-time search returned an invalid response.');
    }
    $timeSearchIds = array_map(
        static fn(array $slot): int => (int)$slot['id'],
        $timeSearchSlots
    );
    if (!in_array($slotFive, $timeSearchIds, true)) {
        throw new RuntimeException('Preferred-time search omitted the matching slot.');
    }
    foreach ($timeSearchSlots as $slot) {
        if (substr((string)$slot['start_time'], 0, 5) < '10:30') {
            throw new RuntimeException('Preferred-time search returned an earlier slot.');
        }
    }
    echo "PASS: preferred-time search excludes earlier slots\n";

    $firstReservation = apiRequest(
        $baseUrl,
        'POST',
        'reservations/create.php',
        $tokens['student_one'],
        ['slot_id' => $slotOne]
    );
    assertStatus($firstReservation, 201, 'create an available reservation');
    $firstReservationId = (int)$firstReservation['json']['reservation_id'];

    assertStatus(
        apiRequest(
            $baseUrl,
            'POST',
            'reservations/create.php',
            $tokens['student_two'],
            ['slot_id' => $slotOne]
        ),
        409,
        'enforce room capacity'
    );
    assertStatus(
        apiRequest(
            $baseUrl,
            'POST',
            'reservations/create.php',
            $tokens['student_one'],
            ['slot_id' => $slotTwo]
        ),
        409,
        'prevent a student booking overlapping slots with different tutors'
    );

    $concurrent = concurrentReservations($baseUrl, [
        ['token' => $tokens['student_three'], 'slot_id' => $slotThree],
        ['token' => $tokens['student_three'], 'slot_id' => $slotFour],
    ]);
    $successes = array_filter($concurrent, fn(array $r): bool => $r['status'] === 201);
    $conflicts = array_filter($concurrent, fn(array $r): bool => $r['status'] === 409);
    if (count($successes) !== 1 || count($conflicts) !== 1) {
        throw new RuntimeException(
            'Concurrent overlapping reservations must yield one success and one conflict.'
        );
    }
    echo "PASS: serialize concurrent overlapping reservations for one student\n";
    foreach ($successes as $response) {
        $concurrentReservationId = (int)$response['json']['reservation_id'];
        $cancelled = apiRequest(
            $baseUrl,
            'POST',
            'reservations/cancel.php?id=' . $concurrentReservationId,
            $tokens['student_three']
        );
        assertStatus($cancelled, 200, 'cancel an active reservation');
        $cancelledStatus = $pdo->prepare(
            'SELECT status FROM reservations WHERE id=?'
        );
        $cancelledStatus->execute([$concurrentReservationId]);
        if ($cancelledStatus->fetchColumn() !== 'cancelled') {
            throw new RuntimeException('Reservation cancellation was not persisted.');
        }
        $pendingReminders = $pdo->prepare(
            "SELECT COUNT(*) FROM reminder_logs
             WHERE reservation_id=? AND status='pending'"
        );
        $pendingReminders->execute([$concurrentReservationId]);
        if ((int)$pendingReminders->fetchColumn() !== 0) {
            throw new RuntimeException('Cancellation left pending reminder records.');
        }
        echo "PASS: cancellation persists and clears pending reminders\n";
    }

    assertStatus(
        apiRequest(
            $baseUrl,
            'POST',
            'admin/complete_reservation.php',
            $tokens['student_one'],
            ['reservation_id' => $firstReservationId]
        ),
        403,
        'deny non-admin completion requests'
    );
    assertStatus(
        apiRequest(
            $baseUrl,
            'POST',
            'admin/complete_reservation.php',
            $tokens['admin'],
            ['reservation_id' => $firstReservationId]
        ),
        409,
        'prevent completion before session end'
    );
    $pdo->prepare(
        'UPDATE availability_slots SET slot_date=DATE_SUB(CURDATE(),INTERVAL 1 DAY)
         WHERE id=?'
    )->execute([$slotOne]);
    assertStatus(
        apiRequest(
            $baseUrl,
            'POST',
            'admin/complete_reservation.php',
            $tokens['admin'],
            ['reservation_id' => $firstReservationId]
        ),
        200,
        'allow an administrator to complete an ended session'
    );
    $status = $pdo->prepare('SELECT status FROM reservations WHERE id=?');
    $status->execute([$firstReservationId]);
    if ($status->fetchColumn() !== 'completed') {
        throw new RuntimeException('Completed reservation status was not persisted.');
    }
    echo "PASS: persist completed reservation status\n";
    $passed = true;
} catch (Throwable $e) {
    fwrite(STDERR, "FAIL: " . $e->getMessage() . "\n");
} finally {
    if ($testUserIds !== []) {
        $userMarks = implode(',', array_fill(0, count($testUserIds), '?'));
        $roomMarks = implode(',', array_fill(0, count($roomIds), '?'));
        try {
            $pdo->beginTransaction();
            $pdo->prepare(
                "DELETE FROM reminder_logs WHERE recipient_user_id IN ($userMarks)"
            )->execute($testUserIds);
            $reservationDelete =
                "DELETE FROM reservations WHERE student_user_id IN ($userMarks)";
            $reservationParams = $testUserIds;
            if ($roomIds !== []) {
                $reservationDelete .=
                        " OR slot_id IN (
                          SELECT id FROM availability_slots WHERE room_id IN ($roomMarks)
                        )";
                $reservationParams = array_merge($reservationParams, $roomIds);
            }
            $pdo->prepare(
                $reservationDelete
            )->execute($reservationParams);
            if ($roomIds !== []) {
                $pdo->prepare(
                    "DELETE FROM availability_slots
                     WHERE tutor_user_id IN ($userMarks) OR room_id IN ($roomMarks)"
                )->execute(array_merge($testUserIds, $roomIds));
            } else {
                $pdo->prepare(
                    "DELETE FROM availability_slots WHERE tutor_user_id IN ($userMarks)"
                )->execute($testUserIds);
            }
            $pdo->prepare(
                "DELETE FROM tutor_subjects WHERE tutor_user_id IN ($userMarks)"
            )->execute($testUserIds);
            $pdo->prepare(
                "DELETE FROM tutor_profiles WHERE user_id IN ($userMarks)"
            )->execute($testUserIds);
            $pdo->prepare(
                "DELETE FROM session_tokens WHERE user_id IN ($userMarks)"
            )->execute($testUserIds);
            $pdo->prepare(
                "DELETE FROM users WHERE id IN ($userMarks)"
            )->execute($testUserIds);
            if ($roomIds !== []) {
                $pdo->prepare(
                    "DELETE FROM rooms WHERE id IN ($roomMarks)"
                )->execute($roomIds);
            }
            $pdo->commit();
        } catch (Throwable $cleanupError) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            fwrite(STDERR, "Fixture cleanup failed: {$cleanupError->getMessage()}\n");
            $passed = false;
        }
    }
}

exit($passed ? 0 : 1);

<?php
require_once __DIR__ . '/config/auth.php';

// Mock session
$_SESSION['user_id'] = 16;
$_SESSION['role'] = 'client';
$_SESSION['_csrf_token'] = bin2hex(random_bytes(32));

// Set up POST
$_SERVER['REQUEST_METHOD'] = 'POST';
$_POST['action'] = 'post_tender_direct';
$_POST['_csrf_token'] = $_SESSION['_csrf_token'];
$_POST['payload'] = json_encode([
    'security_type' => 'Armed Guard',
    'tender_type' => 'permanent',
    'food_accommodation' => 'no',
    'city' => 'Indore',
    'state' => 'Madhya Pradesh',
    'pincode' => '452001',
    'start_date' => date('Y-m-d', strtotime('+20 days')),
    'deadline' => date('Y-m-d', strtotime('+5 days')),
    'duration_months' => 12,
    'duty_type' => 'day',
    'duty_start_time' => '09:00',
    'duty_end_time' => '17:00',
    'num_guards' => 5,
    'price_per_guard' => 20000,
    'schedule_rows' => [['start' => date('Y-m-d', strtotime('+20 days')), 'num_guards' => 5, 'price' => 20000, 'duty_hours' => '8']],
    'schedule_total' => 100000,
    'add_gst' => 'yes',
    'payment_terms' => 'net_30'
]);

// Include handler
require_once __DIR__ . '/api/tenders.php';

<?php
require_once 'admin/config.php';
require_once 'vendor/autoload.php'; // Twilio SDK

use Twilio\Rest\Client;

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    try {
        // Debug: Log received data
        error_log("Received POST data: " . print_r($_POST, true));
        
        // Get form data
        $name = $_POST['name'];
        $email = $_POST['email'];
        $phone = $_POST['phone'];
        $aadhaar = $_POST['aadhaar'];
        $booking_type = $_POST['booking_type'];
        $court_slot = $_POST['selectedSlot'];
        $time_slot = $_POST['time_slot'] ?? null;
        $members_count = $_POST['members_count'] ?? 1;
        $payment_method = $_POST['payment_method'];
        
        // Handle file upload for payment screenshot (only required for online payments)
        $payment_screenshot = null;
        if ($payment_method === 'online') {
            if (isset($_FILES['paymentScreenshot']) && $_FILES['paymentScreenshot']['error'] == 0) {
                $allowed_types = ['image/jpeg', 'image/png', 'image/jpg', 'application/pdf'];
                $file_type = $_FILES['paymentScreenshot']['type'];
                
                if (in_array($file_type, $allowed_types)) {
                    $file_extension = pathinfo($_FILES['paymentScreenshot']['name'], PATHINFO_EXTENSION);
                    $file_name = 'payment_' . time() . '_' . $court_slot . '.' . $file_extension;
                    $upload_path = 'uploads/' . $file_name;
                    
                    if (move_uploaded_file($_FILES['paymentScreenshot']['tmp_name'], $upload_path)) {
                        $payment_screenshot = $file_name;
                    }
                }
            }
        }
        
        // Prepare data based on booking type
        $start_date = null;
        $start_month = null;
        $duration = null;
        
        if ($booking_type == 'daily') {
            $start_date = $_POST['start_date'] ?? $_POST['date'];
            if (empty($time_slot)) {
                throw new Exception('Time slot is required for daily bookings');
            }
        } else {
            $start_month = $_POST['startMonth'];
            $start_date = $_POST['start_date'] ?? null;
            $duration = $_POST['duration'];
            if (empty($time_slot)) {
                throw new Exception('Time slot is required for monthly bookings');
            }
            if (empty($start_date)) {
                throw new Exception('Start date is required for monthly bookings');
            }
        }
        // 🔹 Step 1: define max capacity
$max_capacity = 6;

// 🔹 Step 2: find already booked members for that slot/date
$sql = "SELECT COALESCE(SUM(members_count),0) as booked 
        FROM bookings 
        WHERE court_slot = ? AND time_slot = ? AND start_date = ?";
$stmt = $pdo->prepare($sql);
$stmt->execute([$court_slot, $time_slot, $start_date]);
$alreadyBooked = (int) $stmt->fetchColumn();

// 🔹 Step 3: calculate remaining
$remaining = $max_capacity - $alreadyBooked;

// 🔹 Step 4: validate requested count
if ($members_count > $remaining) {
    // ❌ Not enough seats
    ?>
    <!DOCTYPE html>
    <html lang="en">
    <head>
        <meta charset="UTF-8">
        <title>Booking Failed</title>
        <style>
            body { font-family: "Segoe UI", sans-serif; background:#fff3f3; }
            .container {
                max-width: 600px; margin: 80px auto; padding: 30px;
                background: #fff; border:1px solid #ffcccc; border-radius: 12px;
                text-align:center;
            }
            h1 { color:#d32f2f; }
            .btn-home {
                margin-top:20px; padding:10px 18px; background:#d32f2f;
                color:#fff; text-decoration:none; border-radius:6px;
            }
        </style>
    </head>
    <body>
        <div class="container">
            <h1>⚠ Booking Failed</h1>
            <p>Sorry, only <strong><?= $remaining ?></strong> seats are available for this slot.</p>
            <a href="index.php" class="btn-home">Go Back</a>
        </div>
    </body>
    </html>
    <?php
    exit(); // 🚫 Stop execution, do not insert
}
        // Insert booking into database
        $stmt = $pdo->prepare("
            INSERT INTO bookings (name, email, phone, aadhaar, booking_type, court_slot, 
                                time_slot, members_count, start_date, start_month, duration, 
                                payment_method, payment_screenshot)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $stmt->execute([
            $name, $email, $phone, $aadhaar, $booking_type, $court_slot,
            $time_slot, $members_count, $start_date, $start_month, $duration, 
            $payment_method, $payment_screenshot
        ]);
        
        $booking_id = $pdo->lastInsertId();
        
        // If it's a monthly booking, also insert into monthly_bookings table
        if ($booking_type == 'monthly') {
            $stmt = $pdo->prepare("
                INSERT INTO monthly_bookings (booking_id, court_slot, time_slot, start_month, duration)
                VALUES (?, ?, ?, ?, ?)
            ");
            $stmt->execute([$booking_id, $court_slot, $time_slot, $start_month, $duration]);
        }
        
        // Booking details message
        $bookingDetails = "
        Booking ID: $booking_id
        Name: $name
        Phone: $phone
        Type: $booking_type
        Court: $court_slot
        Time Slot: $time_slot
        Members: $members_count
        Start Date: $start_date
        Duration: $duration
        Payment: $payment_method
        ";
        
        // ✅ Twilio WhatsApp Setup
        $sid    = "AC3ab0d9e1112c802d01295e773e53ab6a";
        $token  = "e9e922f8af28b57257f4eecdecff0a9c";
        $twilio = new Client($sid, $token);
        
        $twilio_whatsapp = "whatsapp:+14155238886"; // Twilio sandbox WhatsApp number
        $admin_number = "whatsapp:+917871845302"; // Admin WhatsApp number
        $user_number = "whatsapp:+91" . $phone;   // User WhatsApp number
        
        // Send WhatsApp to user
        $twilio->messages->create(
            $user_number,
            [
                "from" => $twilio_whatsapp,
                "body" => "Hello $name 👋,\nYour booking has been received successfully!\n\n$bookingDetails"
            ]
        );
        
        // Send WhatsApp to admin
        $twilio->messages->create(
            $admin_number,
            [
                "from" => $twilio_whatsapp,
                "body" => "📢 New Booking Alert!\n\n$bookingDetails"
            ]
        );
        
        // Send success response
        ?>
        <!DOCTYPE html>
        <html lang="en">
        <head>
            <meta charset="UTF-8">
            <title>Booking Confirmation</title>
            <style>
                body {
                    font-family: "Segoe UI", Tahoma, sans-serif;
                    background: #f0f9ff;
                    margin: 0;
                    padding: 0;
                }
                .container {
                    max-width: 600px;
                    margin: 60px auto;
                    background: #fff;
                    border-radius: 16px;
                    box-shadow: 0 6px 25px rgba(0,0,0,0.15);
                    padding: 30px;
                    text-align: center;
                    animation: fadeIn 0.7s ease-in-out;
                }
                h1 {
                    color: #00796b;
                    margin-bottom: 20px;
                }
                .details {
                    text-align: left;
                    margin-top: 20px;
                }
                .details p {
                    margin: 8px 0;
                    font-size: 16px;
                }
                .success {
                    color: #2e7d32;
                    font-weight: bold;
                }
                .btn-home {
                    display: inline-block;
                    margin-top: 25px;
                    padding: 12px 20px;
                    background: #00796b;
                    color: white;
                    text-decoration: none;
                    border-radius: 8px;
                    transition: background 0.3s;
                }
                .btn-home:hover {
                    background: #004d40;
                }
                @keyframes fadeIn {
                    from { opacity: 0; transform: translateY(15px); }
                    to { opacity: 1; transform: translateY(0); }
                }
            </style>
        </head>
        <body>
            <div class="container">
                <h1>🎉 Booking Confirmed!</h1>
                <p class="success">Your booking was submitted successfully.</p>
                <div class="details">
                    <p><strong>Booking ID:</strong> <?= htmlspecialchars($booking_id) ?></p>
                    <p><strong>Name:</strong> <?= htmlspecialchars($name) ?></p>
                    <p><strong>Phone:</strong> <?= htmlspecialchars($phone) ?></p>
                    <p><strong>Type:</strong> <?= htmlspecialchars($booking_type) ?></p>
                    <p><strong>Court:</strong> <?= htmlspecialchars($court_slot) ?></p>
                    <p><strong>Time Slot:</strong> <?= htmlspecialchars($time_slot) ?></p>
                    <p><strong>Members:</strong> <?= htmlspecialchars($members_count) ?></p>
                    <p><strong>Start Date:</strong> <?= htmlspecialchars($start_date) ?></p>
                    <?php if ($duration): ?>
                        <p><strong>Duration:</strong> <?= htmlspecialchars($duration) ?> months</p>
                    <?php endif; ?>
                    <p><strong>Payment:</strong> <?= htmlspecialchars($payment_method) ?></p>
                </div>
                <a href="index.php" class="btn-home">Back to Home</a>
            </div>
        </body>
        </html>
        
        <?php
        
    } catch (Exception $e) {
        error_log("Booking error: " . $e->getMessage());
        
        $response = [
            'success' => false,
            'message' => 'An error occurred while processing your booking. Please try again.',
            'debug' => $e->getMessage()
        ];
        
        echo json_encode($response);
    }
} else {
    header('Location: booking.php');
    exit();
}
?>

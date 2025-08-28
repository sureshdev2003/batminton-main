<?php
session_start();
require_once 'config.php';

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

// Handle slot status updates
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $court_number = $_POST['court_number'];
    $time_slot = $_POST['time_slot'];
    $action = $_POST['action'];
    
    // Update slot status
    $new_status = ($action == 'activate') ? 'active' : 'inactive';
    
    $stmt = $pdo->prepare("UPDATE slots SET status = ? WHERE court_number = ? AND time_slot = ?");
    $stmt->execute([$new_status, $court_number, $time_slot]);
    
    // Log the activity
    $details = "Court $court_number, Time: $time_slot status changed to $new_status";
    logAdminActivity(
        $pdo, 
        $_SESSION['admin_id'], 
        $_SESSION['admin_username'], 
        'update_slot_status', 
        null, 
        null, 
        null, 
        $new_status, 
        $details
    );
    
    // Redirect to avoid form resubmission
    header('Location: manage_slots.php');
    exit();
}

// Handle bulk actions
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['bulk_action'])) {
    $bulk_action = $_POST['bulk_action'];
    $selected_slots = $_POST['selected_slots'] ?? [];
    
    if (!empty($selected_slots)) {
        foreach ($selected_slots as $slot) {
            list($court_number, $time_slot) = explode('|', $slot);
            
            $new_status = ($bulk_action == 'activate') ? 'active' : 'inactive';
            
            $stmt = $pdo->prepare("UPDATE slots SET status = ? WHERE court_number = ? AND time_slot = ?");
            $stmt->execute([$new_status, $court_number, $time_slot]);
            
            // Log the activity
            $details = "Bulk action: Court $court_number, Time: $time_slot status changed to $new_status";
            logAdminActivity(
                $pdo, 
                $_SESSION['admin_id'], 
                $_SESSION['admin_username'], 
                'bulk_update_slots', 
                null, 
                null, 
                null, 
                $new_status, 
                $details
            );
        }
    }
    
    // Redirect to avoid form resubmission
    header('Location: manage_slots.php');
    exit();
}

// Get all slots
$slots = $pdo->query("SELECT * FROM slots ORDER BY court_number, time_slot")->fetchAll();

// Group slots by court for easier display
$courts = [];
foreach ($slots as $slot) {
    $courts[$slot['court_number']][] = $slot;
}

// Get statistics
$totalSlots = $pdo->query("SELECT COUNT(*) FROM slots")->fetchColumn();
$activeSlots = $pdo->query("SELECT COUNT(*) FROM slots WHERE status = 'active'")->fetchColumn();
$inactiveSlots = $pdo->query("SELECT COUNT(*) FROM slots WHERE status = 'inactive'")->fetchColumn();

// Function to log admin activity (same as in dashboard.php)
function logAdminActivity($pdo, $adminId, $adminUsername, $action, $bookingId, $bookingType, $oldStatus, $newStatus, $details) {
    try {
        // Check if admin_logs table exists, create if not
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS admin_logs (
                id INT AUTO_INCREMENT PRIMARY KEY,
                admin_id INT NOT NULL,
                admin_username VARCHAR(255) NOT NULL,
                action VARCHAR(50) NOT NULL,
                booking_id INT NULL,
                booking_type ENUM('daily', 'monthly') NULL,
                old_status ENUM('pending', 'approved', 'rejected') NULL,
                new_status ENUM('pending', 'approved', 'rejected') NULL,
                details TEXT NULL,
                ip_address VARCHAR(45) NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )
        ");
        
        $stmt = $pdo->prepare("
            INSERT INTO admin_logs (admin_id, admin_username, action, booking_id, booking_type, old_status, new_status, details, ip_address)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        
        $ipAddress = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $stmt->execute([$adminId, $adminUsername, $action, $bookingId, $bookingType, $oldStatus, $newStatus, $details, $ipAddress]);
        return true;
    } catch (Exception $e) {
        error_log("Failed to log admin activity: " . $e->getMessage());
        return false;
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Slots - NBA</title>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.4/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Arial', sans-serif;
            background: #f4f6f9;
        }
        
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .header h1 {
            font-size: 1.8rem;
        }
        
        .nav-buttons {
            display: flex;
            gap: 15px;
        }
        
        .nav-btn {
            background: rgba(255, 255, 255, 0.2);
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            text-decoration: none;
            transition: background 0.3s ease;
            display: flex;
            align-items: center;
            gap: 5px;
        }
        
        .nav-btn:hover {
            background: rgba(255, 255, 255, 0.3);
        }
        
        .container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 20px;
        }
        
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            padding: 25px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            text-align: center;
            transition: transform 0.3s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
        }
        
        .stat-card h3 {
            font-size: 2.5rem;
            margin-bottom: 10px;
        }
        
        .stat-card.total h3 { color: #17a2b8; }
        .stat-card.active h3 { color: #28a745; }
        .stat-card.inactive h3 { color: #dc3545; }
        
        .stat-card p {
            color: #666;
            font-size: 1.1rem;
        }
        
        .bulk-actions {
            background: white;
            padding: 20px;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            margin-bottom: 30px;
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .bulk-actions select, .bulk-actions button {
            padding: 10px 15px;
            border-radius: 5px;
            border: 1px solid #ddd;
        }
        
        .bulk-actions button {
            background: #667eea;
            color: white;
            border: none;
            cursor: pointer;
            transition: background 0.3s ease;
        }
        
        .bulk-actions button:hover {
            background: #5a6fd8;
        }
        
        .courts-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }
        
        .court-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .court-header {
            background: #f8f9fa;
            padding: 15px 20px;
            border-bottom: 1px solid #e9ecef;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .court-header h3 {
            margin: 0;
            color: #333;
        }
        
        .court-status {
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }
        
        .status-active {
            background: #d4edda;
            color: #155724;
        }
        
        .status-inactive {
            background: #f8d7da;
            color: #721c24;
        }
        
        .time-slots {
            padding: 15px;
        }
        
        .time-slot {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 0;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .time-slot:last-child {
            border-bottom: none;
        }
        
        .slot-info {
            display: flex;
            flex-direction: column;
        }
        
        .slot-time {
            font-weight: 600;
            color: #333;
        }
        
        .slot-availability {
            font-size: 12px;
            color: #666;
        }
        
        .slot-actions {
            display: flex;
            gap: 10px;
        }
        
        .slot-btn {
            padding: 5px 10px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 12px;
            font-weight: 600;
            transition: all 0.3s ease;
        }
        
        .btn-activate {
            background: #28a745;
            color: white;
        }
        
        .btn-activate:hover {
            background: #218838;
        }
        
        .btn-deactivate {
            background: #dc3545;
            color: white;
        }
        
        .btn-deactivate:hover {
            background: #c82333;
        }
        
        .checkbox-container {
            display: flex;
            align-items: center;
        }
        
        .court-checkbox {
            margin-right: 10px;
        }
        
        .no-slots {
            text-align: center;
            padding: 40px;
            color: #666;
            grid-column: 1 / -1;
        }
        
        @media (max-width: 768px) {
            .courts-container {
                grid-template-columns: 1fr;
            }
            
            .bulk-actions {
                flex-direction: column;
                align-items: stretch;
            }
            
            .nav-buttons {
                flex-direction: column;
                gap: 10px;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <h1><i class="fas fa-cogs"></i> Manage Slots</h1>
        <div class="nav-buttons">
            <a href="dashboard.php" class="nav-btn">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
            <a href="create_admin.php" class="nav-btn">
                <i class="fas fa-user-plus"></i> Create Admin
            </a>
            <a href="logout.php" class="nav-btn">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </div>
    </div>
    
    <div class="container">
        <!-- Statistics -->
        <div class="stats-grid">
            <div class="stat-card total">
                <h3><?php echo $totalSlots; ?></h3>
                <p>Total Slots</p>
            </div>
            <div class="stat-card active">
                <h3><?php echo $activeSlots; ?></h3>
                <p>Active Slots</p>
            </div>
            <div class="stat-card inactive">
                <h3><?php echo $inactiveSlots; ?></h3>
                <p>Inactive Slots</p>
            </div>
        </div>
        
        <!-- Bulk Actions -->
        <form method="POST" class="bulk-actions">
            <select name="bulk_action" required>
                <option value="">-- Bulk Action --</option>
                <option value="activate">Activate Selected</option>
                <option value="deactivate">Deactivate Selected</option>
            </select>
            <button type="submit">Apply</button>
        </form>
        
        <!-- Courts and Time Slots -->
        <form method="POST" id="slotsForm">
            <div class="courts-container">
                <?php if (empty($courts)): ?>
                    <div class="no-slots">
                        <i class="fas fa-calendar-times" style="font-size: 3rem; color: #ddd; margin-bottom: 20px;"></i>
                        <h3>No slots configured</h3>
                        <p>Please add slots to the database.</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($courts as $courtNumber => $courtSlots): 
                        $courtActive = false;
                        $courtInactive = false;
                        
                        foreach ($courtSlots as $slot) {
                            if ($slot['status'] == 'active') {
                                $courtActive = true;
                            } else {
                                $courtInactive = true;
                            }
                        }
                        
                        $courtStatus = ($courtActive && !$courtInactive) ? 'Active' : (($courtInactive && !$courtActive) ? 'Inactive' : 'Mixed');
                    ?>
                        <div class="court-card">
                            <div class="court-header">
                                <div class="checkbox-container">
                                    <input type="checkbox" class="court-checkbox" 
                                           onchange="toggleCourtSlots(this, <?php echo $courtNumber; ?>)">
                                    <h3>Court <?php echo $courtNumber; ?></h3>
                                </div>
                                <span class="court-status <?php echo strtolower($courtStatus); ?>">
                                    <?php echo $courtStatus; ?>
                                </span>
                            </div>
                            <div class="time-slots">
                                <?php foreach ($courtSlots as $slot): ?>
                                    <div class="time-slot">
                                        <div class="slot-info">
                                            <span class="slot-time"><?php echo $slot['time_slot']; ?></span>
                                            <span class="slot-availability">
                                                <?php echo $slot['available_members']; ?> / <?php echo $slot['max_members']; ?> available
                                            </span>
                                        </div>
                                        <div class="slot-actions">
                                            <input type="checkbox" name="selected_slots[]" 
                                                   value="<?php echo $slot['court_number'] . '|' . $slot['time_slot']; ?>" 
                                                   class="slot-checkbox">
                                            <?php if ($slot['status'] == 'active'): ?>
                                                <button type="submit" name="action" value="deactivate" 
                                                        class="slot-btn btn-deactivate">
                                                    <i class="fas fa-times"></i> Deactivate
                                                </button>
                                            <?php else: ?>
                                                <button type="submit" name="action" value="activate" 
                                                        class="slot-btn btn-activate">
                                                    <i class="fas fa-check"></i> Activate
                                                </button>
                                            <?php endif; ?>
                                        </div>
                                        <input type="hidden" name="court_number" value="<?php echo $slot['court_number']; ?>">
                                        <input type="hidden" name="time_slot" value="<?php echo $slot['time_slot']; ?>">
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </form>
    </div>
    
    <script>
        function toggleCourtSlots(checkbox, courtNumber) {
            const courtCard = checkbox.closest('.court-card');
            const slotCheckboxes = courtCard.querySelectorAll('.slot-checkbox');
            
            slotCheckboxes.forEach(slotCheckbox => {
                slotCheckbox.checked = checkbox.checked;
            });
        }
        
        // Add event listener to form to handle individual button clicks
        document.getElementById('slotsForm').addEventListener('click', function(e) {
            if (e.target.classList.contains('slot-btn')) {
                const timeSlot = e.target.closest('.time-slot');
                const courtNumber = timeSlot.querySelector('input[name="court_number"]').value;
                const timeSlotValue = timeSlot.querySelector('input[name="time_slot"]').value;
                const action = e.target.value;
                
                // Create a form and submit it
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '';
                
                const courtInput = document.createElement('input');
                courtInput.type = 'hidden';
                courtInput.name = 'court_number';
                courtInput.value = courtNumber;
                form.appendChild(courtInput);
                
                const timeInput = document.createElement('input');
                timeInput.type = 'hidden';
                timeInput.name = 'time_slot';
                timeInput.value = timeSlotValue;
                form.appendChild(timeInput);
                
                const actionInput = document.createElement('input');
                actionInput.type = 'hidden';
                actionInput.name = 'action';
                actionInput.value = action;
                form.appendChild(actionInput);
                
                document.body.appendChild(form);
                form.submit();
            }
        });
    </script>
</body>
</html>
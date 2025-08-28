<?php
session_start();
require_once 'config.php';
require_once '../vendor/autoload.php'; 

use Dompdf\Dompdf;
use Dompdf\Options;

// Check if admin is logged in
if (!isset($_SESSION['admin_id'])) {
    header('Location: login.php');
    exit();
}

if (isset($_GET['booking_id'])) {
    $booking_id = $_GET['booking_id'];
    
    // Get booking details
    $stmt = $pdo->prepare("SELECT * FROM bookings WHERE id = ? AND status = 'approved'");
    $stmt->execute([$booking_id]);
    $booking = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($booking) {
        // Create PDF options
        $options = new Options();
        $options->set('isHtml5ParserEnabled', true);
        $options->set('isRemoteEnabled', true);
        
        // Initialize Dompdf
        $dompdf = new Dompdf($options);
        
        // Create HTML content for PDF
        $html = '
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>Booking Receipt - #' . $booking['id'] . '</title>
            <style>
                body { font-family: Arial, sans-serif; margin: 40px; }
                .header { text-align: center; margin-bottom: 30px; }
                .logo { font-size: 24px; font-weight: bold; color: #667eea; margin-bottom: 10px; }
                .title { font-size: 20px; margin-bottom: 20px; }
                .details { width: 100%; border-collapse: collapse; margin-bottom: 30px; }
                .details th, .details td { padding: 12px; text-align: left; border-bottom: 1px solid #ddd; }
                .details th { background-color: #f8f9fa; }
                .footer { margin-top: 30px; text-align: center; font-size: 12px; color: #666; }
                .signatures { 
                    display: flex; 
                    justify-content: space-between; 
                    margin-top: 60px;
                }
                .signature-box { 
                    text-align: center; 
                    width: 45%; 
                }
                .signature-line {
                    border-top: 1px solid #000;
                    margin: 40px 0 10px 0;
                    width: 100%;
                }
                .status-approved { 
                    background-color: #d4edda; 
                    color: #155724; 
                    padding: 5px 10px; 
                    border-radius: 4px; 
                    font-weight: bold;
                }
            </style>
        </head>
        <body>
            <div class="header">
                <div class="logo">NBA Court Booking System</div>
                <div class="title">Booking Receipt</div>
            </div>
            
            <table class="details">
                <tr>
                    <th>Booking ID</th>
                    <td>#' . $booking['id'] . '</td>
                </tr>
                <tr>
                    <th>Customer Name</th>
                    <td>' . htmlspecialchars($booking['name']) . '</td>
                </tr>
                <tr>
                    <th>Email</th>
                    <td>' . htmlspecialchars($booking['email']) . '</td>
                </tr>
                <tr>
                    <th>Phone</th>
                    <td>' . htmlspecialchars($booking['phone']) . '</td>
                </tr>
                <tr>
                    <th>Booking Type</th>
                    <td>' . ucfirst($booking['booking_type']) . '</td>
                </tr>
                <tr>
                    <th>Court Number</th>
                    <td>Court ' . $booking['court_slot'] . '</td>
                </tr>
                <tr>
                    <th>Time Slot</th>
                    <td>' . $booking['time_slot'] . '</td>
                </tr>';
        
        if ($booking['booking_type'] == 'daily') {
            $html .= '
                <tr>
                    <th>Date</th>
                    <td>' . date('M d, Y', strtotime($booking['start_date'])) . '</td>
                </tr>';
        } else {
            $html .= '
                <tr>
                    <th>Start Month</th>
                    <td>' . date('M Y', strtotime($booking['start_month'] . '-01')) . '</td>
                </tr>
                <tr>
                    <th>Duration</th>
                    <td>' . $booking['duration'] . ' months</td>
                </tr>';
        }
        
        $html .= '
                <tr>
                    <th>Payment Method</th>
                    <td>' . ucfirst($booking['payment_method']) . '</td>
                </tr>
                <tr>
                    <th>Status</th>
                    <td><span class="status-approved">Approved</span></td>
                </tr>
                <tr>
                    <th>Booking Date</th>
                    <td>' . date('M d, Y H:i', strtotime($booking['created_at'])) . '</td>
                </tr>
            </table>
            
            <!-- Signatures Section -->
            <div class="signatures">
                <div class="signature-box">
                    <div class="signature-line"></div>
                    <div>Incharge Signature</div>
                </div>
                <div class="signature-box">
                    <div class="signature-line"></div>
                    <div>Member Signature</div>
                </div>
            </div>
            
            <div class="footer">
                This is an official receipt from NBA Court Booking System.<br>
                Generated on ' . date('M d, Y H:i') . '
            </div>
        </body>
        </html>';
        
        // Load HTML to Dompdf
        $dompdf->loadHtml($html);
        
        // Set paper size and orientation
        $dompdf->setPaper('A4', 'portrait');
        
        // Render PDF
        $dompdf->render();
        
        // Output PDF
        $dompdf->stream('booking_receipt_' . $booking['id'] . '.pdf', [
            'Attachment' => 1
        ]);
        
        exit();
    }
}

// If booking not found or not approved
header('Location: dashboard.php');
exit();
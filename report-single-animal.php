<?php
require_once("report-auth.php");
require_report_roles(['admin']);
require_once('TCPDF/tcpdf.php');
require_once __DIR__ . '/report-brand.php';

// Check if animal_id is provided
if(isset($_GET['animal_id'])) {
    require_once __DIR__ . '/db.php';

    $animal_id = strtoupper(trim($_GET['animal_id']));
    if ($animal_id === '' || !preg_match('/^[A-Za-z0-9_-]{2,20}$/', $animal_id)) {
        die("Invalid animal ID.");
    }

    // 1. Fetch Animal Basic Details
    $animal_stmt = mysqli_prepare($con, "SELECT * FROM animals WHERE animal_id = ? LIMIT 1");
    mysqli_stmt_bind_param($animal_stmt, "s", $animal_id);
    mysqli_stmt_execute($animal_stmt);
    $animal_result = mysqli_stmt_get_result($animal_stmt);
    $animal = $animal_result ? mysqli_fetch_assoc($animal_result) : null;
    mysqli_stmt_close($animal_stmt);

    if(!$animal) { die("Animal not found."); }

    // 2. Setup PDF
    $pdf = new TCPDF('P', PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
    lms_configure_report_pdf($pdf, 'Animal Report - ' . $animal_id, 'Individual Animal Report');
    $pdf->AddPage();
    $pdf->SetFont('helvetica', '', 10);

    // 3. Create HTML Content
    $html = '<h2>Animal Profile: '.lms_report_h($animal['animal_id']).'</h2>';
    $html .= '<table border="1" cellpadding="5">
                <tr>
                    <td style="font-weight:bold;">Breed:</td><td>'.lms_report_h($animal['breed']).'</td>
                    <td style="font-weight:bold;">Purpose:</td><td>'.lms_report_h($animal['purpose'] ?? '').'</td>
                </tr>
                <tr>
                    <td style="font-weight:bold;">Origin County:</td><td>'.lms_report_h($animal['origin_county'] ?? '').'</td>
                    <td style="font-weight:bold;">Gender:</td><td>'.lms_report_h($animal['gender']).'</td>
                </tr>
                <tr>
                    <td style="font-weight:bold;">Date of Birth:</td><td>'.lms_report_h($animal['date_of_birth']).'</td>
                    <td style="font-weight:bold;">Acquisition Date:</td><td>'.lms_report_h($animal['acquisition_date'] ?? '').'</td>
                </tr>
                <tr>
                    <td style="font-weight:bold;">Status:</td><td>'.lms_report_h($animal['status']).'</td>
                    <td style="font-weight:bold;">Notes:</td><td>'.lms_report_h($animal['notes']).'</td>
                </tr>
              </table><br/><br/>';

    // 4. Fetch Health Records
    $html .= '<h3>Health History</h3>';
    $q_health = "SELECT * FROM health_records WHERE animal_id='$animal_id' ORDER BY event_date DESC";
    $r_health = mysqli_query($con, $q_health);
    $html .= '<table border="1" cellpadding="4">
                <tr style="background-color:#f2f2f2; font-weight:bold;">
                    <th>Date</th><th>Type</th><th>Medicine</th><th>Notes</th>
                </tr>';
    if (mysqli_num_rows($r_health) === 0) {
        $html .= '<tr><td colspan="4">No health records found.</td></tr>';
    } else {
        while($row = mysqli_fetch_assoc($r_health)) {
            $html .= '<tr>
                        <td>'.lms_report_h($row['event_date']).'</td>
                        <td>'.lms_report_h($row['event_type']).'</td>
                        <td>'.lms_report_h($row['med_id']).'</td>
                        <td>'.lms_report_h($row['notes']).'</td>
                      </tr>';
        }
    }
    $html .= '</table><br/>';

    // 5. Fetch Breeding Records
    $html .= '<h3>Breeding History</h3>';
    $q_breed = "SELECT * FROM breeding_records WHERE animal_id='$animal_id' ORDER BY event_date DESC";
    $r_breed = mysqli_query($con, $q_breed);
    $html .= '<table border="1" cellpadding="4">
                <tr style="background-color:#f2f2f2; font-weight:bold;">
                    <th>Date</th><th>Type</th><th>Sire ID</th><th>Notes</th>
                </tr>';
    if (mysqli_num_rows($r_breed) === 0) {
        $html .= '<tr><td colspan="4">No breeding records found.</td></tr>';
    } else {
        while($row = mysqli_fetch_assoc($r_breed)) {
            $html .= '<tr>
                        <td>'.lms_report_h($row['event_date']).'</td>
                        <td>'.lms_report_h($row['event_type']).'</td>
                        <td>'.lms_report_h($row['sire_id']).'</td>
                        <td>'.lms_report_h($row['notes']).'</td>
                      </tr>';
        }
    }
    $html .= '</table><br/>';

    // 6. Fetch Feeding Records (With Costs)
    $html .= '<h3>Feeding History</h3>';
    $q_feed = "SELECT * FROM feeding_records WHERE animal_id='$animal_id' ORDER BY feed_date DESC";
    $r_feed = mysqli_query($con, $q_feed);
    $html .= '<table border="1" cellpadding="4">
                <tr style="background-color:#f2f2f2; font-weight:bold;">
                    <th>Date</th><th>Feed Type</th><th>Qty (KG)</th><th>Cost</th>
                </tr>';
    
    $total_feed_cost = 0;
    if (mysqli_num_rows($r_feed) === 0) {
        $html .= '<tr><td colspan="4">No feeding records found.</td></tr>';
    } else {
        while($row = mysqli_fetch_assoc($r_feed)) {
            // Check if columns exist (in case database wasn't updated yet)
            $cost = isset($row['total_cost']) ? $row['total_cost'] : 0;
            $total_feed_cost += (float)$cost;
            
            $html .= '<tr>
                        <td>'.lms_report_h($row['feed_date']).'</td>
                        <td>'.lms_report_h($row['feed_type']).'</td>
                        <td>'.lms_report_h($row['quantity_kg']).'</td>
                        <td>'.lms_report_h(lms_format_currency($cost)).'</td>
                      </tr>';
        }
    }
    $html .= '</table>';
    $html .= '<h4>Total Feed Cost Incurred: ' . lms_report_h(lms_format_currency($total_feed_cost)) . '</h4>';

    // 7. Fetch Sales Records
    $html .= '<h3>Sales History</h3>';
    $q_sales = "SELECT * FROM sales_records WHERE animal_id='$animal_id' ORDER BY sale_date DESC";
    $r_sales = mysqli_query($con, $q_sales);
    $html .= '<table border="1" cellpadding="4">
                <tr style="background-color:#f2f2f2; font-weight:bold;">
                    <th>Date</th><th>Sale Price</th><th>Buyer</th><th>Buyer Phone</th><th>Notes</th>
                </tr>';
    if (mysqli_num_rows($r_sales) === 0) {
        $html .= '<tr><td colspan="5">No sales records found.</td></tr>';
    } else {
        while($row = mysqli_fetch_assoc($r_sales)) {
            $html .= '<tr>
                        <td>'.lms_report_h($row['sale_date']).'</td>
                        <td>'.lms_report_h(lms_format_currency($row['sale_price'])).'</td>
                        <td>'.lms_report_h($row['buyer_name']).'</td>
                        <td>'.lms_report_h($row['buyer_phone'] ?? '').'</td>
                        <td>'.lms_report_h($row['notes']).'</td>
                      </tr>';
        }
    }
    $html .= '</table><br/>';

    // Output PDF
    $pdf->writeHTML($html, true, false, true, false, '');
    if (ob_get_length()) {
        ob_end_clean();
    }
    $pdf->Output('report_'.$animal_id.'.pdf', 'I');

} else {
    echo "No Animal ID selected.";
}
?>

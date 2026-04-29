<?php
require_once("report-auth.php");
require_report_roles(['admin']);
require_once("TCPDF/tcpdf.php");
require_once __DIR__ . '/report-brand.php';
require_once __DIR__ . '/db.php';

$pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
lms_configure_report_pdf($pdf, 'Feeding Report', 'Generated on: '.date("Y-m-d H:i:s"));
$pdf->AddPage();

$content = '<h1>Feeding Records</h1>
<table border="1" cellpadding="5" cellspacing="0">
    <thead>
        <tr style="background-color:#EAF7EB; color:#1A2F25;">
            <th>Record ID</th>
            <th>Animal ID</th>
            <th>Feed Date</th>
            <th>Feed Type</th>
            <th>Quantity (KG)</th>
            <th>Unit Cost</th>
            <th>Total Cost</th>
            <th>Notes</th>
        </tr>
    </thead>
    <tbody>';

$query = "select * from feeding_records ORDER BY feed_date DESC";
$result = mysqli_query($con, $query);
while ($row = mysqli_fetch_array($result)){
    $unit_cost = isset($row['unit_cost']) ? $row['unit_cost'] : '0.00';
    $total_cost = isset($row['total_cost']) ? $row['total_cost'] : '0.00';
    $content .= '<tr>
                    <td>'.lms_report_h($row['record_id']).'</td>
                    <td>'.lms_report_h($row['animal_id']).'</td>
                    <td>'.lms_report_h($row['feed_date']).'</td>
                    <td>'.lms_report_h($row['feed_type']).'</td>
                    <td>'.lms_report_h($row['quantity_kg']).'</td>
                    <td>'.lms_report_h(lms_format_currency($unit_cost)).'</td>
                    <td>'.lms_report_h(lms_format_currency($total_cost)).'</td>
                    <td>'.lms_report_h($row['notes']).'</td>
                </tr>';
}

$content .= '</tbody></table>';
$pdf->writeHTML($content, true, false, true, false, '');
if (ob_get_length()) {
    ob_end_clean();
}
$pdf->Output('feeding_report.pdf', 'I');
?>

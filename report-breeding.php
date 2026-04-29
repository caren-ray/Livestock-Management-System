<?php
require_once("report-auth.php");
require_report_roles(['admin']);
require_once("TCPDF/tcpdf.php");
require_once __DIR__ . '/report-brand.php';
require_once __DIR__ . '/db.php';

$pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
lms_configure_report_pdf($pdf, 'Breeding Report', 'Generated on: '.date("Y-m-d H:i:s"));
$pdf->AddPage();

$content = '<h1>Breeding Records</h1>
<table border="1" cellpadding="5" cellspacing="0">
    <thead>
        <tr style="background-color:#EAF7EB; color:#1A2F25;">
            <th>Record ID</th>
            <th>Animal ID (Dam)</th>
            <th>Sire ID</th>
            <th>Event Date</th>
            <th>Event Type</th>
            <th>Notes</th>
        </tr>
    </thead>
    <tbody>';

$query = "select * from breeding_records ORDER BY event_date DESC";
$result = mysqli_query($con, $query);
while ($row = mysqli_fetch_array($result)){
    $content .= '<tr>
                    <td>'.lms_report_h($row['record_id']).'</td>
                    <td>'.lms_report_h($row['animal_id']).'</td>
                    <td>'.lms_report_h($row['sire_id']).'</td>
                    <td>'.lms_report_h($row['event_date']).'</td>
                    <td>'.lms_report_h($row['event_type']).'</td>
                    <td>'.lms_report_h($row['notes']).'</td>
                </tr>';
}

$content .= '</tbody></table>';
$pdf->writeHTML($content, true, false, true, false, '');
if (ob_get_length()) {
    ob_end_clean();
}
$pdf->Output('breeding_report.pdf', 'I');
?>

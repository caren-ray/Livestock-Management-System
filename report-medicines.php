<?php
require_once("report-auth.php");
require_report_roles(['admin']);
require_once("TCPDF/tcpdf.php");
require_once __DIR__ . '/report-brand.php';
require_once __DIR__ . '/db.php';

$pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
lms_configure_report_pdf($pdf, 'Medicines Report', 'Generated on: '.date("Y-m-d H:i:s"));
$pdf->AddPage();

$content = '<h1>Medicines Inventory</h1>
<table border="1" cellpadding="5" cellspacing="0">
    <thead>
        <tr style="background-color:#EAF7EB; color:#1A2F25;">
            <th>Medicine ID</th>
            <th>Name</th>
            <th>Type</th>
            <th>Cost</th>
            <th>Description</th>
        </tr>
    </thead>
    <tbody>';

$query = "select * from medicines";
$result = mysqli_query($con, $query);
while ($row = mysqli_fetch_array($result)){
    $content .= '<tr>
                    <td>'.lms_report_h($row['med_id']).'</td>
                    <td>'.lms_report_h($row['med_name']).'</td>
                    <td>'.lms_report_h($row['med_type']).'</td>
                    <td>'.lms_report_h(lms_format_currency($row['med_cost'])).'</td>
                    <td>'.lms_report_h($row['med_desc']).'</td>
                </tr>';
}

$content .= '</tbody></table>';
$pdf->writeHTML($content, true, false, true, false, '');
if (ob_get_length()) {
    ob_end_clean();
}
$pdf->Output('medicines_report.pdf', 'I');
?>

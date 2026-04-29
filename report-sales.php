<?php
require_once("report-auth.php");
require_report_roles(['admin']);
require_once("TCPDF/tcpdf.php");
require_once __DIR__ . '/report-brand.php';
require_once __DIR__ . '/db.php';

$pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
lms_configure_report_pdf($pdf, 'Sales Report', 'Generated on: '.date("Y-m-d H:i:s"));
$pdf->AddPage();

$content = '<h1>Sales Records</h1>
<table border="1" cellpadding="5" cellspacing="0">
    <thead>
        <tr style="background-color:#EAF7EB; color:#1A2F25;">
            <th>Sale ID</th>
            <th>Animal ID</th>
            <th>Sale Date</th>
            <th>Sale Price</th>
            <th>Buyer Name</th>
            <th>Buyer Phone</th>
            <th>Notes</th>
        </tr>
    </thead>
    <tbody>';

$query = "SELECT sale_id, animal_id, sale_date, sale_price, buyer_name, buyer_phone, notes FROM sales_records ORDER BY sale_date DESC";
$result = mysqli_query($con, $query);
while ($row = mysqli_fetch_array($result)){
    $content .= '<tr>
                    <td>'.lms_report_h($row['sale_id']).'</td>
                    <td>'.lms_report_h($row['animal_id']).'</td>
                    <td>'.lms_report_h($row['sale_date']).'</td>
                    <td>'.lms_report_h(lms_format_currency($row['sale_price'])).'</td>
                    <td>'.lms_report_h($row['buyer_name']).'</td>
                    <td>'.lms_report_h($row['buyer_phone']).'</td>
                    <td>'.lms_report_h($row['notes']).'</td>
                </tr>';
}

$content .= '</tbody></table>';
$pdf->writeHTML($content, true, false, true, false, '');
if (ob_get_length()) {
    ob_end_clean();
}
$pdf->Output('sales_report.pdf', 'I');
?>

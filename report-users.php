<?php
require_once("report-auth.php");
require_report_roles(['admin']);
require_once("TCPDF/tcpdf.php");
require_once __DIR__ . '/report-brand.php';
require_once __DIR__ . '/db.php';

$pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
lms_configure_report_pdf($pdf, 'Users Report', 'Generated on: '.date("Y-m-d H:i:s"));
$pdf->AddPage();

$content = '<h1>Registered Users List</h1>
<table border="1" cellpadding="5" cellspacing="0">
    <thead>
        <tr style="background-color:#EAF7EB; color:#1A2F25;">
            <th>User ID</th>
            <th>First Name</th>
            <th>Last Name</th>
            <th>Gender</th>
            <th>Email</th>
            <th>Contact</th>
            <th>County</th>
        </tr>
    </thead>
    <tbody>';

$query = "SELECT pid, fname, lname, gender, email, contact, county FROM userreg ORDER BY pid DESC";
$result = mysqli_query($con, $query);
while ($row = mysqli_fetch_array($result)){
    $content .= '<tr>
                    <td>'.lms_report_h($row['pid']).'</td>
                    <td>'.lms_report_h($row['fname']).'</td>
                    <td>'.lms_report_h($row['lname']).'</td>
                    <td>'.lms_report_h($row['gender']).'</td>
                    <td>'.lms_report_h($row['email']).'</td>
                    <td>'.lms_report_h($row['contact']).'</td>
                    <td>'.lms_report_h($row['county']).'</td>
                </tr>';
}

$content .= '</tbody></table>';
$pdf->writeHTML($content, true, false, true, false, '');
if (ob_get_length()) {
    ob_end_clean();
}
$pdf->Output('users_report.pdf', 'I');
?>

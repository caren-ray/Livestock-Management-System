<?php
require_once("report-auth.php");
require_report_roles(['admin']);
require_once("TCPDF/tcpdf.php");
require_once __DIR__ . '/report-brand.php';
require_once __DIR__ . '/db.php';

// Create new PDF document
$pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
lms_configure_report_pdf($pdf, 'Animals Report', 'Generated on: '.date("Y-m-d H:i:s"));
$pdf->AddPage();

// HTML content
$content = '<h1>Animals List</h1>
<table border="1" cellpadding="5" cellspacing="0">
    <thead>
        <tr style="background-color:#EAF7EB; color:#1A2F25;">
            <th>Animal ID</th>
            <th>Notes</th>
            <th>Breed</th>
            <th>Purpose</th>
            <th>Origin County</th>
            <th>Gender</th>
            <th>Date of Birth</th>
            <th>Acquisition Date</th>
            <th>Status</th>
        </tr>
    </thead>
    <tbody>';

// Fetch data
$query = "SELECT animal_id, notes, breed, purpose, origin_county, gender, date_of_birth, acquisition_date, status FROM animals ORDER BY animal_id";
$result = mysqli_query($con, $query);
while ($row = mysqli_fetch_array($result)){
    $content .= '<tr>
                    <td>'.lms_report_h($row['animal_id']).'</td>
                    <td>'.lms_report_h($row['notes']).'</td>
                    <td>'.lms_report_h($row['breed']).'</td>
                    <td>'.lms_report_h($row['purpose']).'</td>
                    <td>'.lms_report_h($row['origin_county']).'</td>
                    <td>'.lms_report_h($row['gender']).'</td>
                    <td>'.lms_report_h($row['date_of_birth']).'</td>
                    <td>'.lms_report_h($row['acquisition_date']).'</td>
                    <td>'.lms_report_h($row['status']).'</td>
                </tr>';
}

$content .= '</tbody></table>';
$pdf->writeHTML($content, true, false, true, false, '');
if (ob_get_length()) {
    ob_end_clean();
}
$pdf->Output('animals_report.pdf', 'I');
?>

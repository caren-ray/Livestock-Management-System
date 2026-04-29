<?php

function lms_report_h($value) {
  return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function lms_report_logo_path() {
  $source_logo = __DIR__ . '/brand-logo-report.png';
  if (!file_exists($source_logo)) {
    return '';
  }

  $images_dir = defined('K_PATH_IMAGES') ? K_PATH_IMAGES : __DIR__ . '/TCPDF/examples/images/';
  if (!is_dir($images_dir)) {
    return '';
  }

  $target_logo = rtrim($images_dir, '/\\') . DIRECTORY_SEPARATOR . 'lms-report-logo.png';

  if (file_exists($target_logo) && md5_file($target_logo) === md5_file($source_logo)) {
    return basename($target_logo);
  }

  if (!is_writable($images_dir)) {
    return '';
  }

  if (!@copy($source_logo, $target_logo)) {
    return '';
  }

  if (!file_exists($target_logo)) {
    return '';
  }

  return basename($target_logo);
}

function lms_configure_report_pdf($pdf, $title, $subtitle) {
  $logo = lms_report_logo_path();
  $logo_width = $logo !== '' ? 18 : 0;

  $pdf->SetCreator(PDF_CREATOR);
  $pdf->SetTitle($title);
  $pdf->SetHeaderData($logo, $logo_width, 'Livestock Management System', $subtitle);
  $pdf->setHeaderFont(Array(PDF_FONT_NAME_MAIN, '', 11));
  $pdf->setFooterFont(Array(PDF_FONT_NAME_DATA, '', PDF_FONT_SIZE_DATA));
  $pdf->SetDefaultMonospacedFont(PDF_FONT_MONOSPACED);
  $pdf->SetHeaderMargin(6);
  $pdf->SetMargins(15, 30, 15);
  $pdf->SetAutoPageBreak(TRUE, 12);
  $pdf->setImageScale(PDF_IMAGE_SCALE_RATIO);
}

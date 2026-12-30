<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/email_template.php';
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
  'ok'      => true,
  'billing' => cw_billing_off() ? 'off' : 'stripe',
  'price'   => 20,
  'mail'    => cw_mail_enabled(),
]);

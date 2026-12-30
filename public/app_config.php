<?php
require_once __DIR__ . '/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
  'ok'      => true,
  'billing' => cw_billing_off() ? 'off' : 'stripe',
  'price'   => 20,
]);

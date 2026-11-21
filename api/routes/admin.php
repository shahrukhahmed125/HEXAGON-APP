<?php
/** Admin console. Split by topic; every action here is admin-only (enforced in api/index.php). */

require_once __DIR__ . '/customer.php';
require_once __DIR__ . '/employee.php';
require __DIR__ . '/admin_ops.php';
require __DIR__ . '/admin_people.php';
require __DIR__ . '/admin_money.php';
require __DIR__ . '/admin_setup.php';

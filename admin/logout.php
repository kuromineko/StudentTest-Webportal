<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
logout_admin();
set_flash('info', 'ออกจากระบบฝ่ายวิชาการเรียบร้อยแล้ว');
redirect('../admin_login.php');


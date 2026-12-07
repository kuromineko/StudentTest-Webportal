<?php
require_once __DIR__ . '/includes/bootstrap.php';
logout_student();
set_flash('info', 'ออกจากระบบนักเรียนเรียบร้อยแล้ว');
redirect('index.php');


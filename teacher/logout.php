<?php
require_once dirname(__DIR__) . '/includes/bootstrap.php';
logout_teacher();
set_flash('info', 'ออกจากระบบครูผู้สอนเรียบร้อยแล้ว');
redirect('../teacher_login.php');


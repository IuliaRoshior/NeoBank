<?php
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
verify_post();
logout_user();
redirect('/index.php');

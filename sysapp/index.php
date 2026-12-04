<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/broken_link.php';

renderBrokenLinkPage(getBrandName($pdo));

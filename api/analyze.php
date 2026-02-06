<?php
declare(strict_types=1);

require __DIR__ . '/src/AnalyzeController.php';
require __DIR__ . '/src/Crawler.php';
require __DIR__ . '/src/HttpClient.php';
require __DIR__ . '/src/Url.php';
require __DIR__ . '/src/SiteInspector.php';

use App\AnalyzeController;

$controller = new AnalyzeController();
$controller->handle();

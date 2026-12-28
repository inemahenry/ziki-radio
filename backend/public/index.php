<?php

header('Content-Type: application/json');

echo json_encode([
    'project' => 'ZIKI Radio',
    'status' => 'Backend running'
]);
<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-auth.php';

require_admin_auth();

$query = $_GET;
$query['view'] = 'subscriptions';

header(
    'Location: ' .
    app_url(
        'admin/users.php'
    ) .
    '?' .
    http_build_query(
        $query
    )
);

exit;

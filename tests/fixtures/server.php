<?php
// Router for `php -S` used by WebServiceHealthCheckCurlTest.
switch (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) {
    case '/ok':
        echo 'ok';
        break;
    case '/big':
        echo str_repeat('a', 2 * 1024 * 1024);
        break;
    case '/slow-redirect':
        usleep(700000);
        header('Location: /slow-redirect', true, 302);
        break;
    case '/to-ftp':
        header('Location: ftp://example.com/', true, 302);
        break;
    default:
        http_response_code(404);
}

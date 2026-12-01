<?php
// Routeur du serveur PHP intégré : fichiers existants servis tels quels, le reste à Symfony.
if (is_file(__DIR__.'/../public'.urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)))) {
    return false;
}
$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/../public/index.php';
require $_SERVER['SCRIPT_FILENAME'];

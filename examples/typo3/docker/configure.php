<?php

// Prepares the local installation after "typo3 setup": site configuration with the theme and the frontend login, a
// folder for frontend users, user groups, a "Login" page with the login content element, and the provider file.

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

use Symfony\Component\Yaml\Yaml;

$root = dirname(__DIR__);
$db = new PDO('mysql:host=db;dbname=typo3;charset=utf8mb4', 'typo3', 'typo3', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$now = time();
$insert = static function (string $table, array $row) use ($db): int {
    $db->prepare(sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, implode(', ', array_keys($row)), implode(', ', array_fill(0, count($row), '?'))))->execute(array_values($row));

    return (int) $db->lastInsertId();
};

// The root page imported by the theme, or a new one.
$rootPage = (int) $db->query('SELECT uid FROM pages WHERE is_siteroot = 1 AND deleted = 0 AND pid = 0 ORDER BY uid LIMIT 1')->fetchColumn();
if ($rootPage === 0) {
    $rootPage = $insert('pages', ['pid' => 0, 'title' => 'Home', 'slug' => '/', 'doktype' => 1, 'is_siteroot' => 1, 'tstamp' => $now, 'crdate' => $now]);
}

// Site configuration: an existing one gets the dependencies, otherwise one is created.
$siteFiles = glob($root . '/config/sites/*/config.yaml') ?: [];
$siteFile = $siteFiles[0] ?? $root . '/config/sites/main/config.yaml';
$site = is_file($siteFile) ? Yaml::parseFile($siteFile) : [
    'rootPageId' => $rootPage,
    'languages' => [['title' => 'English', 'enabled' => true, 'languageId' => 0, 'base' => '/', 'locale' => 'en_US.UTF-8', 'navigationTitle' => 'English', 'flag' => 'us']],
];
$site['base'] = 'http://localhost:8080/';
$site['dependencies'] = array_values(array_unique([...($site['dependencies'] ?? []), 'typo3/theme-camino', 'oidcauthentication/frontend']));
@mkdir(dirname($siteFile), 0o775, true);
file_put_contents($siteFile, Yaml::dump($site, 10, 2));

// Users, groups and the login page.
$usersFolder = $insert('pages', ['pid' => $rootPage, 'title' => 'Users', 'slug' => '/users', 'doktype' => 254, 'sorting' => 99999, 'tstamp' => $now, 'crdate' => $now]);
$insert('fe_groups', ['uid' => 1, 'pid' => $usersFolder, 'title' => 'Members', 'tstamp' => $now, 'crdate' => $now]);
$insert('be_groups', [
    'uid' => 1, 'pid' => 0, 'title' => 'Editors', 'tstamp' => $now, 'crdate' => $now,
    'db_mountpoints' => (string) $rootPage, 'groupMods' => 'web_layout,web_list,page_preview,media_management',
    'tables_select' => 'pages,tt_content,sys_file,sys_file_reference', 'tables_modify' => 'pages,tt_content,sys_file_reference',
    'pagetypes_select' => '1,254', 'explicit_allowdeny' => '',
]);
$loginPage = $insert('pages', ['pid' => $rootPage, 'title' => 'Login', 'slug' => '/login', 'doktype' => 1, 'sorting' => 99998, 'tstamp' => $now, 'crdate' => $now]);
$insert('tt_content', ['pid' => $loginPage, 'CType' => 'oidcauthentication_login', 'header' => 'Sign in', 'colPos' => 0, 'sorting' => 256, 'tstamp' => $now, 'crdate' => $now]);

// The provider file, with the folder for new frontend users.
file_put_contents($root . '/config/system/oidcauthentication.yaml', str_replace('{USERS_FOLDER}', (string) $usersFolder, (string) file_get_contents(__DIR__ . '/oidcauthentication.yaml')));

printf("Configured site %s (root page %d), login page %d, users folder %d.\n", basename(dirname($siteFile)), $rootPage, $loginPage, $usersFolder);

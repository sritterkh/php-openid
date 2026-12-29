<?php

// Prepares the local installation after "contao:migrate": a theme with a layout, a website with a login page (content
// element "OpenID Connect login"), a page for members only, the member group "Members" and the user group "Editors".

declare(strict_types=1);

$db = new PDO('mysql:host=db;dbname=contao;charset=utf8mb4', 'contao', 'contao', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$now = time();
$insert = static function (string $table, array $row) use ($db): int {
    $columns = implode(', ', array_map(static fn(string $column): string => '`' . $column . '`', array_keys($row)));
    $db->prepare(sprintf('INSERT INTO %s (%s) VALUES (%s)', $table, $columns, implode(', ', array_fill(0, count($row), '?'))))->execute(array_values($row));

    return (int) $db->lastInsertId();
};

$insert('tl_member_group', ['id' => 1, 'tstamp' => $now, 'name' => 'Members']);
$insert('tl_user_group', ['id' => 1, 'tstamp' => $now, 'name' => 'Editors', 'modules' => serialize(['article']), 'alexf' => serialize([])]);

$theme = $insert('tl_theme', ['tstamp' => $now, 'name' => 'Local']);
$layout = $insert('tl_layout', [
    'pid' => $theme, 'tstamp' => $now, 'name' => 'Default', 'rows' => '1rw', 'cols' => '1cl',
    'modules' => serialize([['mod' => '0', 'col' => 'main', 'enable' => '1']]),
]);
$root = $insert('tl_page', [
    'pid' => 0, 'sorting' => 128, 'tstamp' => $now, 'title' => 'OpenID Connect for Contao', 'type' => 'root', 'alias' => 'root',
    'language' => 'en', 'fallback' => 1, 'useSSL' => 0, 'includeLayout' => 1, 'layout' => $layout, 'published' => 1,
]);
$page = static function (string $title, string $alias, int $sorting, array $extra = []) use ($insert, $root, $now): int {
    return $insert('tl_page', ['pid' => $root, 'sorting' => $sorting, 'tstamp' => $now, 'title' => $title, 'type' => 'regular', 'alias' => $alias, 'published' => 1] + $extra);
};
$content = static function (int $page, string $type, array $fields) use ($insert, $now): void {
    $article = $insert('tl_article', ['pid' => $page, 'sorting' => 128, 'tstamp' => $now, 'title' => 'Content', 'inColumn' => 'main', 'published' => 1]);
    $insert('tl_content', ['pid' => $article, 'ptable' => 'tl_article', 'sorting' => 128, 'tstamp' => $now, 'type' => $type] + $fields);
};

$home = $page('Home', 'index', 128);
$content($home, 'text', ['headline' => serialize(['unit' => 'h1', 'value' => 'Welcome']), 'text' => '<p><a href="login">Sign in</a> · <a href="members">Members only</a></p>']);
$login = $page('Login', 'login', 256);
$content($login, 'oidcauthentication_login', ['headline' => serialize(['unit' => 'h1', 'value' => 'Sign in'])]);
$members = $page('Members', 'members', 384, ['protected' => 1, 'groups' => serialize(['1'])]);
$content($members, 'text', ['headline' => serialize(['unit' => 'h1', 'value' => 'Members only']), 'text' => '<p>Only members of the group "Members" see this page.</p>']);

printf("Configured the website (root page %d) with the login page %d and the members page %d.\n", $root, $login, $members);

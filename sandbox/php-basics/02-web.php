<?php

/*
 * Что это: Учебная веб-страница на чистом PHP (ЛР 3).
 * Что делает: Читает параметр name из адреса и безопасно (с экранированием) выводит приветствие.
 */

declare(strict_types=1);

// Параметр из HTTP-запроса: /02-web.php?name=Anna
$name = trim((string) ($_GET['name'] ?? 'Гость'));

?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Parsimony — PHP Sandbox</title>
</head>
<body>

<h1>Parsimony</h1>

<p>
    Здравствуйте,
    <?= htmlspecialchars($name, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8') ?>
</p>

</body>
</html>

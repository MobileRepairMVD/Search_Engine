<?php
$mysqli = new mysqli("localhost", "root", "", "search_engine");

$query = isset($_GET["q"]) ? $mysqli->real_escape_string($_GET["q"]) : "";

$results = [];
if ($query !== "") {
    $sql = "SELECT * FROM pages WHERE content LIKE '%$query%' ORDER BY last_indexed DESC LIMIT 20";
    $res = $mysqli->query($sql);
    while ($row = $res->fetch_assoc()) {
        $results[] = $row;
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Motor de Búsqueda</title>
    <style>
        body { font-family: Arial; background: #f4f4f4; padding: 30px; }
        .result { background: white; padding: 15px; margin-bottom: 10px; border-radius: 8px; }
        .result a { color: blue; font-size: 18px; text-decoration: none; }
    </style>
</head>
<body>
    <h1>Buscador</h1>
    <form method="GET">
        <input type="text" name="q" value="<?= htmlspecialchars($query) ?>" style="width:300px;">
        <input type="submit" value="Buscar">
    </form>

    <?php if ($query !== ""): ?>
        <h2>Resultados para "<?= htmlspecialchars($query) ?>"</h2>
        <?php foreach ($results as $r): ?>
            <div class="result">
                <a href="<?= $r['url'] ?>" target="_blank"><?= $r['title'] ?: $r['url'] ?></a>
                <p><?= substr($r['description'], 0, 200) ?>...</p>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</body>
</html>

<?php
$conn = new mysqli("localhost", "crawler", "tu_password_segura", "search_engine");
if ($conn->connect_error) die("Error DB: " . $conn->connect_error);

$q = isset($_GET['q']) ? trim($_GET['q']) : "";
$tab = isset($_GET['tab']) ? $_GET['tab'] : "all";
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$results_per_page = 10;
$offset = ($page - 1) * $results_per_page;

function highlight($text, $query) {
    return preg_replace("/(" . preg_quote($query, "/") . ")/i", '<mark>$1</mark>', $text);
}

function snippet_with_highlight($text, $query, $radius = 80) {
    $text = preg_replace('/\s+/', ' ', strip_tags($text));
    $text = preg_replace('/(\d+\.){2,}\d+/', '', $text);
    $text = substr($text, 0, 1000);
    $pos = stripos($text, $query);
    if ($pos === false) return substr($text, 0, 160) . '...';
    $start = max(0, $pos - $radius);
    $snippet = substr($text, $start, $radius * 2);
    return '...' . highlight($snippet, $query) . '...';
}

function getTotalIndexed($conn) {
    $res = $conn->query("SELECT COUNT(*) as total FROM pages");
    $row = $res->fetch_assoc();
    return $row['total'];
}

function getRelatedQuestions($term) {
    return [
        "¿Qué es $term?",
        "¿Para qué sirve $term?",
        "¿Cómo usar $term?",
        "¿Dónde encontrar $term en Uruguay?"
    ];
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Motor de Búsqueda - MobileRepair</title>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <style>
        body {
            margin: 0;
            background-color: #111518;
            font-family: Arial, sans-serif;
            color: #eee;
            padding: 0;
        }
        .center {
            display: flex;
            flex-direction: column;
            align-items: center;
            padding-top: 60px;
        }
        .logo {
            max-width: 250px;
            width: 60%;
            margin-bottom: 20px;
        }
        form {
            width: 100%;
            max-width: 600px;
            display: flex;
            margin-bottom: 10px;
        }
        input[type="text"] {
            flex: 1;
            padding: 12px 20px;
            font-size: 16px;
            border: none;
            border-radius: 25px 0 0 25px;
            outline: none;
        }
        button {
            padding: 12px 20px;
            font-size: 16px;
            background-color: #3a3f44;
            color: white;
            border: none;
            border-radius: 0 25px 25px 0;
            cursor: pointer;
        }
        .tabs {
            margin-top: 30px;
            text-align: center;
        }
        .tabs a {
            margin: 0 15px;
            text-decoration: none;
            color: #ccc;
            font-weight: bold;
            border-bottom: 3px solid transparent;
            padding-bottom: 5px;
        }
        .tabs a.active {
            color: white;
            border-color: #ccc;
        }
        .results {
            max-width: 900px;
            margin: 20px auto;
            padding: 10px 20px;
        }
        .result {
            margin-bottom: 25px;
        }
        .result a.title {
            color: #4ea4ff;
            font-size: 18px;
            text-decoration: none;
        }
        .result .url {
            color: #aaa;
            font-size: 14px;
        }
        .images-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 15px;
        }
        .images-grid .img-box {
            background: #222;
            border-radius: 8px;
            overflow: hidden;
            padding: 10px;
        }
        .images-grid img {
            width: 100%;
            height: auto;
            border-radius: 4px;
        }
        .images-grid .caption {
            font-size: 14px;
            margin-top: 5px;
            color: #ccc;
        }
        mark {
            background-color: yellow;
            color: black;
        }
        .counter {
            margin-top: 15px;
            color: #bbb;
            font-size: 15px;
        }
        .pagination {
            text-align: center;
            margin: 20px 0;
        }
        .pagination a {
            color: #ccc;
            text-decoration: none;
            margin: 0 5px;
        }
        .pagination a.active {
            font-weight: bold;
            color: white;
        }
        .related {
            margin: 20px auto;
            max-width: 900px;
            padding: 10px 20px;
            background: #1b1f22;
            border-radius: 8px;
        }
        .related h4 {
            margin-bottom: 10px;
        }
        .related ul {
            list-style: disc;
            padding-left: 20px;
        }
    </style>
</head>
<body>
<div class="center">
    <a href="https://www.mobilerepair.com.uy/search/">
        <img src="logo.png" alt="Logo" class="logo" style="cursor:pointer;">
    </a>
    <form action="/search/" method="get">
        <input type="text" name="q" placeholder="Buscar..." value="<?= htmlspecialchars($q) ?>" autofocus>
        <button type="submit">Buscar</button>
    </form>
    <?php if (!$q): ?>
        <div class="counter">
            Sitios indexados: <?= number_format(getTotalIndexed($conn)) ?>
        </div>
    <?php endif; ?>
</div>

<?php if ($q): ?>
    <div class="tabs">
        <a href="?q=<?= urlencode($q) ?>&tab=all" class="<?= $tab == 'all' ? 'active' : '' ?>">Todo</a>
        <a href="?q=<?= urlencode($q) ?>&tab=docs" class="<?= $tab == 'docs' ? 'active' : '' ?>">Texto</a>
        <a href="?q=<?= urlencode($q) ?>&tab=images" class="<?= $tab == 'images' ? 'active' : '' ?>">Imágenes</a>
    </div>

    <div class="results">
        <?php
        $q_safe = $conn->real_escape_string($q);
        $like = "%" . $q_safe . "%";

        if ($tab === "images") {
            $img_sql = "SELECT image_url, page_url, alt_text FROM images WHERE image_url LIKE '$like' OR alt_text LIKE '$like' LIMIT 30";
            $res = $conn->query($img_sql);
            echo "<div class='images-grid'>";
            while ($row = $res->fetch_assoc()) {
                echo "<div class='img-box'>";
                echo "<a href='{$row['page_url']}' target='_blank'><img src='{$row['image_url']}' alt='img'></a>";
                echo "<div class='caption'>" . highlight($row['alt_text'], $q) . "</div>";
                echo "</div>";
            }
            echo "</div>";
        } else {
            $where = ($tab === 'docs') ? "AND type IN ('doc','pdf')" : "";
            $sql = "
                SELECT SQL_CALC_FOUND_ROWS url, title, description, content
                FROM pages
                WHERE (title LIKE '$like' OR description LIKE '$like' OR content LIKE '$like')
                $where
                LIMIT $results_per_page OFFSET $offset
            ";
            $res = $conn->query($sql);
            $totalRes = $conn->query("SELECT FOUND_ROWS() as total")->fetch_assoc()['total'];

            while ($row = $res->fetch_assoc()) {
                $url = $row['url'];
                $host = parse_url($url, PHP_URL_HOST);
                $favicon = "https://www.google.com/s2/favicons?sz=32&domain=" . $host;
                $title = highlight(mb_strimwidth($row['title'], 0, 60, '...'), $q);
                $desc = highlight(mb_strimwidth($row['description'], 0, 160, '...'), $q);
                $snippet = snippet_with_highlight($row['content'], $q);

                echo "<div class='result'>";
                echo "<div class='url'><img src='$favicon' style='vertical-align:middle;'> $url</div>";
                echo "<a class='title' href='$url' target='_blank'>$title</a>";
                echo "<p>$desc</p>";
                echo "<p>$snippet</p>";
                echo "</div>";
            }

            if ($totalRes > $results_per_page) {
                $totalPages = ceil($totalRes / $results_per_page);
                echo "<div class='pagination'>";
                for ($i = 1; $i <= $totalPages && $i <= 20; $i++) {
                    $cls = ($i == $page) ? "class='active'" : "";
                    echo "<a href='?q=" . urlencode($q) . "&tab=$tab&page=$i' $cls>$i</a>";
                }
                echo "</div>";
            }

            echo "<div class='related'>";
            echo "<h4>Preguntas relacionadas</h4><ul>";
            foreach (getRelatedQuestions($q) as $question) {
                echo "<li><a href='?q=" . urlencode($question) . "'>$question</a></li>";
            }
            echo "</ul></div>";
        }
        ?>
    </div>
<?php endif; ?>
<footer style="text-align:center; color:#bbb; padding: 20px 0; background-color:#111518; font-size:14px; margin-top:40px;">
    <a href="https://www.mobilerepair.com.uy" style="color:#bbb; text-decoration:none;">www.mobilerepair.com.uy</a> &copy; <?= date("Y") ?> | 
    <a href="https://www.mobilerepair.com.uy/search/terminos.php" style="color:#bbb; text-decoration:none;">Términos y condiciones</a>
</footer>
</body>
</html>

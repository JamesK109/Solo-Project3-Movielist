<?php
declare(strict_types=1);

$method = $_SERVER["REQUEST_METHOD"] ?? "GET";

/**
 * Method override for shared hosts:
 * POST /movies/123?_method=DELETE
 * POST /movies/123?_method=PUT
 */
if ($method === "POST" && isset($_GET["_method"])) {
  $method = strtoupper((string)$_GET["_method"]);
}

// Robust path parsing (works even when PATH_INFO is missing)
$path = $_SERVER["PATH_INFO"] ?? "";
if ($path === "" || $path === "/") {
  $uri = parse_url($_SERVER["REQUEST_URI"] ?? "", PHP_URL_PATH) ?: "";
  $script = $_SERVER["SCRIPT_NAME"] ?? ""; // e.g. /api/api.php

  // Remove the script prefix from the URI to get "/movies/123"
  if ($script !== "" && str_starts_with($uri, $script)) {
    $path = substr($uri, strlen($script));
  } else {
    // Fallback: if SCRIPT_NAME isn't matching for some reason
    $path = $uri;
  }
}
if ($path === "") $path = "/";$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method === 'POST' && isset($_GET['_method'])) {
  $method = strtoupper($_GET['_method']);
}

/**
 * Solo Project 3 API (MySQL + PDO)
 * Endpoints:
 *   GET    /movies?page=1&pageSize=10&q=&genre=&watched=&sort=title&dir=asc
 *   POST   /movies
 *   PUT    /movies/{id}
 *   DELETE /movies/{id}
 *   GET    /stats?pageSize=10
 */

// ---------- Headers ----------
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Origin: *"); // ok for class project
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Access-Control-Allow-Headers: Content-Type");

if ($_SERVER["REQUEST_METHOD"] === "OPTIONS") {
  http_response_code(204);
  exit;
}

// ---------- Helpers ----------
function respond($data, int $status = 200): void {
  http_response_code($status);
  echo json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
  exit;
}
function errorOut(string $msg, int $status = 400): void {
  respond(["error" => $msg], $status);
}
function getJsonBody(): array {
  $raw = file_get_contents("php://input");
  $obj = json_decode($raw ?: "{}", true);
  return is_array($obj) ? $obj : [];
}
function str_clean($v): string {
  return trim((string)($v ?? ""));
}
function toBoolInt($v): int {
  // Accept true/false, "true"/"false", 1/0, "1"/"0"
  $b = filter_var($v, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
  if ($b === null) {
    return ((string)$v === "1") ? 1 : 0;
  }
  return $b ? 1 : 0;
}
function validateMovie(array $m): array {
  $title = str_clean($m["title"] ?? "");
  $genre = str_clean($m["genre"] ?? "");
  $year  = $m["year"] ?? null;
  $rating = $m["rating"] ?? null;

  if ($title === "") return [false, "Title is required."];
  if ($genre === "") return [false, "Genre is required."];
  if (!is_numeric($year)) return [false, "Year must be a number."];

  $y = (int)$year;
  $currentYear = (int)date("Y");
  if ($y < 1888 || $y > $currentYear + 1) return [false, "Year must be between 1888 and " . ($currentYear + 1) . "."];

  if ($rating !== null && $rating !== "") {
    if (!is_numeric($rating)) return [false, "Rating must be a number."];
    $r = (float)$rating;
    if ($r < 1 || $r > 10) return [false, "Rating must be between 1 and 10."];
  }

  $img = str_clean($m["image_url"] ?? "");
  if ($img !== "" && strlen($img) > 255) return [false, "Image URL is too long (max 255)."];

  return [true, ""];
}

// ---------- DB Connection (env vars required) ----------
$DB_HOST = getenv("DB_HOST") ?: ($_ENV["DB_HOST"] ?? "");
$DB_NAME = getenv("DB_NAME") ?: ($_ENV["DB_NAME"] ?? "");
$DB_USER = getenv("DB_USER") ?: ($_ENV["DB_USER"] ?? "");
$DB_PASS = getenv("DB_PASS") ?: ($_ENV["DB_PASS"] ?? "");

if ($DB_HOST === "" || $DB_NAME === "" || $DB_USER === "") {
  errorOut("Server not configured: missing DB_HOST/DB_NAME/DB_USER env vars.", 500);
}

try {
  $pdo = new PDO(
    "mysql:host={$DB_HOST};dbname={$DB_NAME};charset=utf8mb4",
    $DB_USER,
    $DB_PASS,
    [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]
  );
} catch (Throwable $e) {
  errorOut("Database connection failed.", 500);
}


// Whitelist sorting
$allowedSort = [
  "title" => "title",
  "genre" => "genre",
  "year" => "year",
  "rating" => "rating",
  "created_at" => "created_at"
];

// ---------- GET /stats ----------
if ($method === "GET" && $path === "/stats") {
  $pageSize = isset($_GET["pageSize"]) ? (int)$_GET["pageSize"] : 10;
  if (!in_array($pageSize, [5,10,20,50], true)) $pageSize = 10;

  $total = (int)$pdo->query("SELECT COUNT(*) AS c FROM movies")->fetch()["c"];
  $watched = (int)$pdo->query("SELECT COUNT(*) AS c FROM movies WHERE watched=1")->fetch()["c"];

  $avgRow = $pdo->query("SELECT AVG(rating) AS avgRating FROM movies WHERE rating IS NOT NULL")->fetch();
  $avgRating = $avgRow["avgRating"] !== null ? (float)$avgRow["avgRating"] : null;

  $topGenreRow = $pdo->query("SELECT genre, COUNT(*) AS c FROM movies GROUP BY genre ORDER BY c DESC LIMIT 1")->fetch();
  $topGenre = $topGenreRow ? $topGenreRow["genre"] : null;

  $genreCounts = [];
  foreach ($pdo->query("SELECT genre, COUNT(*) AS c FROM movies GROUP BY genre ORDER BY c DESC") as $r) {
    $genreCounts[$r["genre"]] = (int)$r["c"];
  }

  respond([
    "total" => $total,
    "pageSize" => $pageSize,          
    "watched" => $watched,
    "avgRating" => $avgRating,
    "topGenre" => $topGenre,
    "genreCounts" => $genreCounts
  ]);
}

// ---------- GET /movies (paged + search/filter/sort) ----------
if ($method === "GET" && $path === "/movies") {
  $page = isset($_GET["page"]) ? (int)$_GET["page"] : 1;
  if ($page < 1) $page = 1;

  $pageSize = isset($_GET["pageSize"]) ? (int)$_GET["pageSize"] : 10;
  if (!in_array($pageSize, [5,10,20,50], true)) $pageSize = 10;

  $q = str_clean($_GET["q"] ?? "");
  $genre = str_clean($_GET["genre"] ?? "");
  $watchedParam = str_clean($_GET["watched"] ?? ""); // "watched" | "unwatched" | ""

  $sortKey = str_clean($_GET["sort"] ?? "created_at");
  $dir = strtolower(str_clean($_GET["dir"] ?? "desc"));
  if (!isset($allowedSort[$sortKey])) $sortKey = "created_at";
  if (!in_array($dir, ["asc","desc"], true)) $dir = "desc";
  $sortCol = $allowedSort[$sortKey];

  // WHERE builder
  $where = [];
  $params = [];

  if ($q !== "") {
    $where[] = "(title LIKE :q OR genre LIKE :q OR year LIKE :q)";
    $params[":q"] = "%" . $q . "%";
  }
  if ($genre !== "") {
    $where[] = "genre = :genre";
    $params[":genre"] = $genre;
  }
  if ($watchedParam === "watched") {
    $where[] = "watched = 1";
  } elseif ($watchedParam === "unwatched") {
    $where[] = "watched = 0";
  }

  $whereSql = count($where) ? ("WHERE " . implode(" AND ", $where)) : "";

  // Count total with filters
  $countSql = "SELECT COUNT(*) AS c FROM movies {$whereSql}";
  $stmt = $pdo->prepare($countSql);
  $stmt->execute($params);
  $total = (int)$stmt->fetch()["c"];

  $totalPages = (int)ceil($total / $pageSize);
  if ($totalPages < 1) $totalPages = 1;
  if ($page > $totalPages) $page = $totalPages;

  $offset = ($page - 1) * $pageSize;

  $listSql = "SELECT id, title, genre, year, rating, watched, image_url
              FROM movies
              {$whereSql}
              ORDER BY {$sortCol} {$dir}, id {$dir}
              LIMIT :limit OFFSET :offset";
  $stmt = $pdo->prepare($listSql);

  foreach ($params as $k => $v) $stmt->bindValue($k, $v);
  $stmt->bindValue(":limit", $pageSize, PDO::PARAM_INT);
  $stmt->bindValue(":offset", $offset, PDO::PARAM_INT);

  $stmt->execute();
  $movies = $stmt->fetchAll();

  // Normalize watched to boolean for JS
  foreach ($movies as &$m) {
    $m["watched"] = ((int)$m["watched"]) === 1;
    $m["rating"] = ($m["rating"] !== null) ? (float)$m["rating"] : null;
  }

  respond([
    "movies" => $movies,
    "page" => $page,
    "pageSize" => $pageSize,
    "total" => $total,
    "totalPages" => $totalPages
  ]);
}

// ---------- POST /movies ----------
if ($method === "POST" && $path === "/movies") {
  $body = getJsonBody();
  [$ok, $msg] = validateMovie($body);
  if (!$ok) errorOut($msg, 422);

  $title = str_clean($body["title"] ?? "");
  $genre = str_clean($body["genre"] ?? "");
  $year = (int)$body["year"];
  $rating = ($body["rating"] === "" || $body["rating"] === null) ? null : (float)$body["rating"];
  $watched = toBoolInt($body["watched"] ?? false);
  $imageUrl = str_clean($body["image_url"] ?? "");
  if ($imageUrl === "") $imageUrl = null;

  $stmt = $pdo->prepare("INSERT INTO movies (title, genre, year, rating, watched, image_url) VALUES (?, ?, ?, ?, ?, ?)");
  $stmt->execute([$title, $genre, $year, $rating, $watched, $imageUrl]);

  $id = (int)$pdo->lastInsertId();
  $row = $pdo->prepare("SELECT id, title, genre, year, rating, watched, image_url FROM movies WHERE id=?");
  $row->execute([$id]);
  $movie = $row->fetch();

  $movie["watched"] = ((int)$movie["watched"]) === 1;
  $movie["rating"] = ($movie["rating"] !== null) ? (float)$movie["rating"] : null;

  respond($movie, 201);
}

// ---------- PUT /movies/{id} ----------
if ($method === "PUT" && preg_match("#^/movies/(\d+)$#", $path, $m)) {
  $id = (int)$m[1];
  $body = getJsonBody();
  [$ok, $msg] = validateMovie($body);
  if (!$ok) errorOut($msg, 422);

  $title = str_clean($body["title"] ?? "");
  $genre = str_clean($body["genre"] ?? "");
  $year = (int)$body["year"];
  $rating = ($body["rating"] === "" || $body["rating"] === null) ? null : (float)$body["rating"];
  $watched = toBoolInt($body["watched"] ?? false);
  $imageUrl = str_clean($body["image_url"] ?? "");
  if ($imageUrl === "") $imageUrl = null;

  $stmt = $pdo->prepare("UPDATE movies SET title=?, genre=?, year=?, rating=?, watched=?, image_url=? WHERE id=?");
  $stmt->execute([$title, $genre, $year, $rating, $watched, $imageUrl, $id]);

  if ($stmt->rowCount() === 0) {
    // Could be "no change" OR not found. Check existence:
    $chk = $pdo->prepare("SELECT COUNT(*) AS c FROM movies WHERE id=?");
    $chk->execute([$id]);
    if ((int)$chk->fetch()["c"] === 0) errorOut("Movie not found.", 404);
  }

  $row = $pdo->prepare("SELECT id, title, genre, year, rating, watched, image_url FROM movies WHERE id=?");
  $row->execute([$id]);
  $movie = $row->fetch();

  $movie["watched"] = ((int)$movie["watched"]) === 1;
  $movie["rating"] = ($movie["rating"] !== null) ? (float)$movie["rating"] : null;

  respond($movie);
}

// ---------- DELETE /movies/{id} ----------
if ($method === "DELETE" && preg_match("#^/movies/(\d+)$#", $path, $m)) {
  $id = (int)$m[1];

  $stmt = $pdo->prepare("DELETE FROM movies WHERE id=?");
  $stmt->execute([$id]);

  if ($stmt->rowCount() === 0) errorOut("Movie not found.", 404);
  respond(["ok" => true]);
}

errorOut("Route not found. Use /movies or /stats.", 404);
<?php
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../src/helpers.php';
$config = require __DIR__ . '/../src/config.php';

$dsn = "mysql:host={$config['db']['host']};dbname={$config['db']['name']};charset={$config['db']['charset']}";
$pdo = new PDO($dsn, $config['db']['user'], $config['db']['pass'], [
  PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
  PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
]);

$auth = new Auth($pdo, $config);

// CORS (development)
header("Access-Control-Allow-Origin: *");
header("Access-Control-Allow-Headers: Authorization, Content-Type");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
if($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;

$path = $_GET['p'] ?? '/';
$method = $_SERVER['REQUEST_METHOD'];

function getJsonBody(){ $b = file_get_contents('php://input'); return $b ? json_decode($b, true) : []; }

/* ROUTES:
  POST /register
  POST /login
  GET /posts
  POST /posts (auth, multipart)
  DELETE /posts/{id} (auth, owner/admin)
  POST /posts/{id}/like (auth)
  DELETE /posts/{id}/like (auth)
  POST /posts/{id}/comments (auth)
  GET /posts/{id}/comments
*/

if($path === '/register' && $method === 'POST') {
  $data = getJsonBody();
  if(empty($data['username']) || empty($data['email']) || empty($data['password'])) {
    jsonResponse(['error'=>'username, email dan password wajib'], 400);
  }
  $pw = password_hash($data['password'], PASSWORD_DEFAULT);
  $stmt = $pdo->prepare("INSERT INTO users (username,email,password_hash,display_name) VALUES (?,?,?,?)");
  try {
    $stmt->execute([$data['username'],$data['email'],$pw,$data['display_name'] ?? null]);
    jsonResponse(['message'=>'registered'], 201);
  } catch(PDOException $e) {
    jsonResponse(['error'=>$e->getMessage()], 400);
  }
}

if($path === '/login' && $method === 'POST') {
  $data = getJsonBody();
  if(empty($data['email']) || empty($data['password'])) jsonResponse(['error'=>'email & password required'], 400);
  $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
  $stmt->execute([$data['email']]);
  $user = $stmt->fetch();
  if(!$user || !password_verify($data['password'], $user['password_hash'])) jsonResponse(['error'=>'invalid credentials'], 401);
  $token = $auth->generateToken($user);
  jsonResponse(['token'=>$token, 'user'=>['id'=>$user['id'],'username'=>$user['username'],'display_name'=>$user['display_name']]]);
}

/* GET /posts */
if($path === '/posts' && $method === 'GET') {
  $stmt = $pdo->query("SELECT p.*, u.username, u.display_name FROM posts p JOIN users u ON p.user_id = u.id ORDER BY p.created_at DESC");
  $posts = $stmt->fetchAll();
  // Add counts
  foreach($posts as &$p){
    $ps = $pdo->prepare("SELECT COUNT(*) as cnt FROM likes WHERE post_id=?");
    $ps->execute([$p['id']]); $p['likes'] = (int)$ps->fetchColumn();
    $pc = $pdo->prepare("SELECT COUNT(*) FROM comments WHERE post_id=?");
    $pc->execute([$p['id']]); $p['comments'] = (int)$pc->fetchColumn();
    // prepend image URL if exists
    if($p['image_path']) {
      $p['image_url'] = (isset($_SERVER['REQUEST_SCHEME']) ? $_SERVER['REQUEST_SCHEME'] : 'http') . '://' . $_SERVER['HTTP_HOST'] . '/uploads/' . basename($p['image_path']);
    } else $p['image_url'] = null;
  }
  jsonResponse(['posts'=>$posts]);
}

/* POST /posts -> multipart/form-data */
if($path === '/posts' && $method === 'POST') {
  $user = $auth->authenticateFromHeader();
  if(!$user) jsonResponse(['error'=>'unauthorized'], 401);

  // Using $_POST & $_FILES
  $caption = $_POST['caption'] ?? null;
  $file = $_FILES['image'] ?? null;
  $uploadDir = $config['upload_dir'];
  if(!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);

  $image_path = null;
  if($file && $file['tmp_name']) {
    // basic validation
    $allowed = ['image/jpeg','image/png','image/gif','image/webp'];
    if(!in_array($file['type'], $allowed)) jsonResponse(['error'=>'unsupported image type'], 400);
    $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
    $filename = uniqid('img_') . '.' . $ext;
    $dest = $uploadDir . '/' . $filename;
    if(!move_uploaded_file($file['tmp_name'], $dest)) jsonResponse(['error'=>'upload failed'], 500);
    $image_path = $dest;
  }

  $stmt = $pdo->prepare("INSERT INTO posts (user_id,caption,image_path) VALUES (?,?,?)");
  $stmt->execute([$user['sub'], $caption, $image_path]);
  $id = $pdo->lastInsertId();
  jsonResponse(['message'=>'posted','post_id'=>$id], 201);
}

/* DELETE /posts/{id} */
if(preg_match('#^/posts/(\d+)$#', $path, $m) && $method === 'DELETE') {
  $postId = intval($m[1]);
  $user = $auth->authenticateFromHeader(); if(!$user) jsonResponse(['error'=>'unauthorized'],401);
  // check ownership or admin
  $ps = $pdo->prepare("SELECT * FROM posts WHERE id=?"); $ps->execute([$postId]); $post = $ps->fetch();
  if(!$post) jsonResponse(['error'=>'not found'],404);
  if($post['user_id'] != $user['sub'] && $user['role'] !== 'admin') jsonResponse(['error'=>'forbidden'],403);
  // delete image file if exists
  if($post['image_path'] && file_exists($post['image_path'])) unlink($post['image_path']);
  $del = $pdo->prepare("DELETE FROM posts WHERE id=?"); $del->execute([$postId]);
  jsonResponse(['message'=>'deleted']);
}

/* POST /posts/{id}/like */
if(preg_match('#^/posts/(\d+)/like$#', $path, $m) && $method === 'POST') {
  $postId = intval($m[1]);
  $user = $auth->authenticateFromHeader(); if(!$user) jsonResponse(['error'=>'unauthorized'],401);
  try {
    $ins = $pdo->prepare("INSERT INTO likes (user_id,post_id) VALUES (?,?)");
    $ins->execute([$user['sub'], $postId]);
    jsonResponse(['message'=>'liked']);
  } catch(PDOException $e){
    jsonResponse(['error'=>'already liked or invalid'],400);
  }
}

/* DELETE /posts/{id}/like */
if(preg_match('#^/posts/(\d+)/like$#', $path, $m) && $method === 'DELETE') {
  $postId = intval($m[1]);
  $user = $auth->authenticateFromHeader(); if(!$user) jsonResponse(['error'=>'unauthorized'],401);
  $del = $pdo->prepare("DELETE FROM likes WHERE user_id=? AND post_id=?");
  $del->execute([$user['sub'], $postId]);
  jsonResponse(['message'=>'unliked']);
}

/* POST /posts/{id}/comments */
if(preg_match('#^/posts/(\d+)/comments$#', $path, $m) && $method === 'POST') {
  $postId = intval($m[1]);
  $user = $auth->authenticateFromHeader(); if(!$user) jsonResponse(['error'=>'unauthorized'],401);
  $data = getJsonBody();
  if(empty($data['content'])) jsonResponse(['error'=>'content required'],400);
  $ins = $pdo->prepare("INSERT INTO comments (user_id,post_id,content) VALUES (?,?,?)");
  $ins->execute([$user['sub'],$postId,$data['content']]);
  jsonResponse(['message'=>'commented','comment_id'=>$pdo->lastInsertId()],201);
}

/* GET /posts/{id}/comments */
if(preg_match('#^/posts/(\d+)/comments$#', $path, $m) && $method === 'GET') {
  $postId = intval($m[1]);
  $s = $pdo->prepare("SELECT c.*, u.username, u.display_name FROM comments c JOIN users u ON c.user_id = u.id WHERE c.post_id=? ORDER BY c.created_at ASC");
  $s->execute([$postId]); $rows = $s->fetchAll();
  jsonResponse(['comments'=>$rows]);
}

jsonResponse(['error'=>'unknown route'],404);

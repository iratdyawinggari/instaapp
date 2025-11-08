<?php
use \Firebase\JWT\JWT;
use \Firebase\JWT\Key;

class Auth {
  private $config;
  private $pdo;
  public function __construct($pdo, $config) {
    $this->pdo = $pdo;
    $this->config = $config;
  }

  public function generateToken($user) {
    $now = time();
    $payload = [
      'iat' => $now,
      'exp' => $now + 60*60*24, // 24 jam
      'sub' => $user['id'],
      'username' => $user['username'],
      'role' => $user['role']
    ];
    return JWT::encode($payload, $this->config['jwt_secret'], 'HS256');
  }

  public function authenticateFromHeader() {
    $headers = getallheaders();
    if(!isset($headers['Authorization'])) return null;
    $auth = $headers['Authorization'];
    if(strpos($auth, 'Bearer ') !== 0) return null;
    $token = substr($auth, 7);
    try {
      $decoded = JWT::decode($token, new Key($this->config['jwt_secret'], 'HS256'));
      return (array)$decoded;
    } catch(Exception $e) {
      return null;
    }
  }
}

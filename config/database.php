<?php
class Database {
    private $serverName = "WIN-4GH4FD4EO7N";
    private $database = "RanUser";
    private $username = "sa";
    private $password = "Septomic@!";
    private $conn;

    public function connect() {
        try {
            $dsn = "sqlsrv:Server={$this->serverName};Database={$this->database}";
            $this->conn = new PDO($dsn, $this->username, $this->password);
            $this->conn->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); // Throw exceptions
            return $this->conn;
        } catch (PDOException $e) {
            die(json_encode([
                "success" => false,
                "message" => "Connection failed: " . $e->getMessage()
            ]));
        }
    }

    public function disconnect() {
        $this->conn = null;
    }
}

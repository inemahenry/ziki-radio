<?php
declare(strict_types=1);

final class Database
{
    public static function connect(array $config): PDO
    {
        $name = $config['database'];
        if (!preg_match('/^ziki_radio(?:_test_[a-f0-9]{12})?$/D', $name)) {
            throw new RuntimeException('Invalid ZIKI database');
        }
        $db = new PDO("mysql:host=127.0.0.1;port=3306;dbname=$name;charset=utf8mb4",
            $config['user'], $config['password'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_TIMEOUT => 3,
                PDO::MYSQL_ATTR_MULTI_STATEMENTS => false,
            ]);
        $db->exec("SET SESSION time_zone = '+00:00', sql_mode = 'STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
        return $db;
    }
}

function query(PDO $db, string $sql, array $values = []): PDOStatement
{
    $statement = $db->prepare($sql);
    $statement->execute($values);
    return $statement;
}

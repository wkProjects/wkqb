<?php

declare(strict_types=1);

namespace Wkqb\Tests\Support;

use PDO;
use WkProjects\WebCore\Database;

/**
 * Creates the test database from schema.sql and fills it with a small, known data set:
 * the bot BOT_ID, whose master is USER (MASTER_ID) and which COMANAGER manages too,
 * and OUTSIDER without any bot.
 */
final class TestDatabase
{
    public const PASSWORD = 'tester123';
    public const USER = 'tester';
    public const MASTER_ID = 1;
    public const COMANAGER = 'comanager';
    public const COMANAGER_ID = 2;
    public const OUTSIDER = 'outsider';
    public const OUTSIDER_ID = 3;

    public const BOT_ID = 'abcdef1234';
    /** The {id} in the URLs of the bot pages (/admin/config/{id}) */
    public const BOT_PUBLIC_ID = 1001;
    public const BOT_NAME = 'TestBot';
    public const BOT_CHAT = 'testchat';
    public const BOT_SERVER = '1';

    /** Argon2id hash of PASSWORD, with the parameters of WkProjects\WebCore\Password */
    private const PASSWORD_HASH = '$argon2id$v=19$m=16384,t=6,p=4$cEF4cEI5aXhTS3BsNlFtbA$W5fAKHoOYCXdGsePUYLkm17FzS1Esr3kaO9u0u1pvLQ';

    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $db = TestEnv::database();
            self::$pdo = new PDO("mysql:host={$db['host']};port={$db['port']};charset=utf8mb4", $db['user'], $db['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // like the application (Database): timestamps in the tests' SQL are UTC
                \Pdo\Mysql::ATTR_INIT_COMMAND => "SET time_zone = '+00:00'",
            ]);
        }
        return self::$pdo;
    }

    public static function reset(): void
    {
        $name = TestEnv::database()['name'];
        $pdo = self::pdo();
        $pdo->exec("DROP DATABASE IF EXISTS `{$name}`");
        $pdo->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
        $pdo->exec("USE `{$name}`");
        // the whole dump in one go: pdo_mysql runs multiple statements and throws on an error in any of them
        $pdo->exec((string) file_get_contents(dirname(__DIR__, 2) . '/schema.sql'));
        self::seed($pdo);
    }

    /**
     * An empty database of its own on the test server, beside the test database: "wkqb_<purpose>_test" for
     * TEST_DB_NAME=wkqb_test. Deleted first if it exists; drop it with dropScratch() when done.
     */
    public static function scratch(string $purpose): Database
    {
        $settings = TestEnv::database();
        $name = substr($settings['name'], 0, -strlen('_test')) . "_{$purpose}_test";
        self::dropScratch($purpose);
        self::pdo()->exec("CREATE DATABASE `{$name}` CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci");
        return new Database(['name' => $name, 'sslCaFile' => null] + $settings);
    }

    public static function dropScratch(string $purpose): void
    {
        $name = substr(TestEnv::database()['name'], 0, -strlen('_test')) . "_{$purpose}_test";
        self::pdo()->exec("DROP DATABASE IF EXISTS `{$name}`");
    }

    /**
     * The first row, or null if there is none.
     *
     * @param list<mixed> $params
     * @return array<string, mixed>|null
     */
    public static function row(string $sql, array $params = []): ?array
    {
        $row = self::query($sql, $params)->fetch();
        return is_array($row) ? $row : null;
    }

    /**
     * The first column of the first row, or null if there is no row (e.g. a COUNT(*)).
     *
     * @param list<mixed> $params
     */
    public static function value(string $sql, array $params = []): mixed
    {
        $value = self::query($sql, $params)->fetchColumn();
        return $value === false ? null : $value;
    }

    /**
     * A statement without result (INSERT, UPDATE, DELETE).
     *
     * @param list<mixed> $params
     */
    public static function run(string $sql, array $params = []): void
    {
        self::query($sql, $params);
    }

    /**
     * Encrypts a bot password like encryptSodiumPw() with the test key.
     *
     * @return array{nonce: string, password: string}
     */
    public static function encrypt(string $value): array
    {
        $nonce = random_bytes(SODIUM_CRYPTO_STREAM_NONCEBYTES);
        $key = base64_decode(WebServer::SODIUM_KEY, true);
        return [
            'nonce' => base64_encode($nonce),
            'password' => base64_encode(sodium_crypto_stream_xor($value, $nonce, (string) $key)),
        ];
    }

    private static function seed(PDO $pdo): void
    {
        $insertUser = $pdo->prepare('INSERT INTO `users` (`id`, `nick`, `password`, `mail`) VALUES (?, ?, ?, ?)');
        $insertUser->execute([self::MASTER_ID, self::USER, self::PASSWORD_HASH, 'tester@example.org']);
        $insertUser->execute([self::COMANAGER_ID, self::COMANAGER, self::PASSWORD_HASH, 'comanager@example.org']);
        $insertUser->execute([self::OUTSIDER_ID, self::OUTSIDER, self::PASSWORD_HASH, 'outsider@example.org']);

        $password = self::encrypt(FakeWebkicks::PASSWORD);
        $pdo->prepare(
            'INSERT INTO `bots` (`b_id`, `b_public_id`, `b_server`, `b_cid`, `b_name`, `b_sodium_pw`, `b_sodium_nonce`, `b_master`,
                `b_quotes`, `b_chatmaster`, `b_quiztitles`, `b_quizquestions`, `b_quizanswers`)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            self::BOT_ID, self::BOT_PUBLIC_ID, self::BOT_SERVER, self::BOT_CHAT, self::BOT_NAME,
            $password['password'], $password['nonce'], self::MASTER_ID,
            "Erster Spruch\nZweiter Spruch", self::USER,
            'Hauptstädte', 'Deutschland?%SEP%Frankreich?', 'Berlin%SEP%Paris',
        ]);

        $insertManager = $pdo->prepare('INSERT INTO `user_bots` (`u_id`, `u_name`, `b_id`, `b_name`, `type`) VALUES (?, ?, ?, ?, ?)');
        $insertManager->execute([self::MASTER_ID, self::USER, self::BOT_ID, self::BOT_NAME, 'data']);
        $insertManager->execute([self::COMANAGER_ID, self::COMANAGER, self::BOT_ID, self::BOT_NAME, 'id']);
    }

    /** @param list<mixed> $params */
    private static function query(string $sql, array $params): \PDOStatement
    {
        $statement = self::pdo()->prepare($sql);
        $statement->execute($params);
        return $statement;
    }
}

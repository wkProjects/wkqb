<?php

declare(strict_types=1);

namespace Wkqb\Tests\Support;

/**
 * PHP's built-in web server on web/ with the test environment, one instance for the whole run.
 * Also runs bin/console in the same environment. Webkicks,
 * Kubernetes and the image registry are faked by the same server (router.php), so no test needs the network.
 */
final class WebServer
{
    /** base64 of 32 bytes, only for the tests */
    public const SODIUM_KEY = 'dGVzdC1rZXktdGVzdC1rZXktdGVzdC1rZXktMzJieXQ=';
    /** Signs the captcha's challenges (Wkqb\Captcha); tests sign their own with it, see RegistrationTest */
    public const ALTCHA_HMAC_KEY = 'test-altcha-key';

    /** Bearer token of /metrics */
    public const METRICS_TOKEN = 'test-metrics-token';

    private static ?self $instance = null;

    /** @var resource */
    private $process;
    public readonly string $url;
    private readonly string $errorLog;
    private int $logOffset = 0;
    /** @var array<string, string> */
    private readonly array $env;
    /** @var list<string> */
    private readonly array $phpSettings;
    private readonly string $root;

    private function __construct()
    {
        $port = self::freePort();
        $this->url = "http://127.0.0.1:{$port}/";
        $root = $this->root = dirname(__DIR__, 2);
        $this->errorLog = (string) tempnam(sys_get_temp_dir(), 'wkqb-php-errors-');
        $stateDir = sys_get_temp_dir() . '/wkqb-test-' . getmypid();
        @mkdir($stateDir);
        // the test process inspects the fakes' state too
        putenv("FAKE_STATE_DIR={$stateDir}");
        $db = TestEnv::database();

        // every value the code reads is set, so a local .env can't fill in anything (Dotenv doesn't overwrite)
        $env = [
            'DB_HOST' => $db['host'],
            'DB_PORT' => (string) $db['port'],
            'DB_USER' => $db['user'],
            'DB_PASS' => $db['pass'],
            'DB_NAME' => $db['name'],
            'DB_SSL' => '0',
            'MAILER_DSN' => 'null://null',
            'COOLIFY_URL' => rtrim($this->url, '/'),
            'SODIUM_KEY' => self::SODIUM_KEY,
            'ALTCHA_HMAC_KEY' => self::ALTCHA_HMAC_KEY,
            'METRICS_TOKEN' => self::METRICS_TOKEN,
            'KUBE_API_ENDPOINT' => $this->url . '__k8s',
            'KUBE_API_TOKEN' => FakeKubernetes::TOKEN,
            'KUBE_CA_CERT' => '',
            'WEBKICKS_FETCH_URL' => $this->url . '__webkicks/{server}/',
            'BOT_REGISTRY_URL' => $this->url . '__registry',
            'FAKE_STATE_DIR' => $stateDir,
            'TZ' => 'Europe/Berlin',
            // the pages call the fakes on this same server, so it needs more than one worker
            'PHP_CLI_SERVER_WORKERS' => '4',
            'PATH' => (string) getenv('PATH'),
        ];

        $this->env = $env;
        // production error settings (E_ALL & ~E_DEPRECATED), but shown and logged so tests see them
        $this->phpSettings = [
            '-d', 'display_errors=1',
            '-d', 'html_errors=0',
            '-d', 'error_reporting=' . (E_ALL & ~E_DEPRECATED),
            '-d', 'log_errors=1',
            '-d', 'error_log=' . $this->errorLog,
            '-d', 'variables_order=EGPCS',
            '-d', 'short_open_tag=0',
            // no APCu: cached values would survive the database reset between test classes
            '-d', 'apc.enabled=0',
        ];
        $cmd = [
            PHP_BINARY,
            ...$this->phpSettings,
            '-S', "127.0.0.1:{$port}",
            '-t', "{$root}/web",
            __DIR__ . '/router.php',
        ];
        $process = proc_open($cmd, [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, "{$root}/web", $env);
        if ($process === false) {
            throw new \RuntimeException('Could not start the test web server');
        }
        $this->process = $process;
        for ($i = 0; $i < 50; $i++) {
            $socket = @fsockopen('127.0.0.1', $port);
            if ($socket !== false) {
                fclose($socket);
                register_shutdown_function(function () use ($stateDir): void {
                    proc_terminate($this->process);
                    array_map('unlink', glob("{$stateDir}/*") ?: []);
                    @rmdir($stateDir);
                    @unlink($this->errorLog);
                });
                return;
            }
            usleep(100_000);
        }
        throw new \RuntimeException("Test web server did not start on port {$port}");
    }

    public static function get(): self
    {
        return self::$instance ??= new self();
    }

    /**
     * Runs a console command (bin/console) in the test environment, as Coolify's scheduler does.
     *
     * @return array{int, string} exit code, output (stdout and stderr)
     */
    public function runConsole(string ...$arguments): array
    {
        // the CLI as in production: no $_ENV (variables_order without "E"), bin/console has to cope
        $settings = array_map(static fn (string $s): string => $s === 'variables_order=EGPCS' ? 'variables_order=GPCS' : $s, $this->phpSettings);
        $cmd = [PHP_BINARY, ...$settings, "{$this->root}/bin/console", '--no-ansi', ...array_values($arguments)];
        $process = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $this->root, $this->env);
        if ($process === false) {
            throw new \RuntimeException('Could not run bin/console');
        }
        $output = stream_get_contents($pipes[1]) . stream_get_contents($pipes[2]);
        return [proc_close($process), $output];
    }

    /** PHP errors logged since the last call (warnings, uncaught exceptions, error_log() of the app). */
    public function newErrors(): string
    {
        clearstatcache();
        $content = (string) file_get_contents($this->errorLog);
        $new = substr($content, $this->logOffset);
        $this->logOffset = strlen($content);
        return $new;
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new \RuntimeException('No free port');
        }
        $name = (string) stream_socket_get_name($socket, false);
        fclose($socket);
        return (int) substr((string) strrchr($name, ':'), 1);
    }
}

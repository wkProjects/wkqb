<?php

declare(strict_types=1);

namespace Wkqb;

use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;
use Wkqb\Http\Response;

/**
 * Renders the Twig templates in templates/. HTML is escaped automatically; templates receive prepared
 * data and never query the database. Every page extends layout.html.twig, which gets its data from Layout.
 */
final class View
{
    private readonly Environment $twig;

    public function __construct(private readonly string $templateDir, private readonly Layout $layout, private readonly string $baseUrl)
    {
        $this->twig = new Environment(new FilesystemLoader($templateDir), [
            'cache' => sys_get_temp_dir() . '/wkqb-twig',
            'auto_reload' => true,          // recompile when a template changed
            'strict_variables' => true,     // a typo in a variable name is an error, not empty output
            'autoescape' => 'html',
        ]);
        $this->twig->addGlobal('base_url', $baseUrl);
        $this->twig->addFunction(new TwigFunction('asset', $this->asset(...)));
    }

    /**
     * @param array<string, mixed> $vars
     */
    public function page(string $template, array $vars = [], int $status = 200): Response
    {
        return new Response($this->twig->render($template, $vars + ['layout' => $this->layout->data()]), $status, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => "default-src 'self' ; script-src 'self' 'unsafe-inline' ; style-src 'self' 'unsafe-inline'; frame-ancestors 'none' ; form-action 'self' ; base-uri {$this->baseUrl}/; manifest-src 'none' ; ",
            'Referrer-Policy' => 'no-referrer',
            'X-Content-Type-Options' => 'nosniff',
            'X-XSS-Protection' => '1; mode=block',
        ]);
    }

    /**
     * URL of a file in web/ with a version from its content: {{ asset('style/style.css') }} gives
     * "/style/style.css?v=1a2b3c4d". A changed file gets a new URL, so browsers don't keep an old copy.
     */
    public function asset(string $path): string
    {
        $path = ltrim($path, '/');
        $root = ($_SERVER['DOCUMENT_ROOT'] ?? '') !== '' ? $_SERVER['DOCUMENT_ROOT'] : dirname($this->templateDir) . '/web';
        $hash = @hash_file('crc32b', rtrim((string) $root, '/') . '/' . $path);
        return '/' . $path . ($hash === false ? '' : "?v={$hash}");
    }
}

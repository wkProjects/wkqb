<?php

declare(strict_types=1);

namespace Wkqb;

use Symfony\Component\HttpFoundation\Response;

/**
 * The hangman pictures in the chosen colour: /hangman/{mode}/{rrggbb}/hm{n}.gif. The GIFs in web/hangman/
 * are drawn in ff6600, which is replaced in the palette. Needs no database, so it runs before the bootstrap.
 */
final class HangmanImage
{
    public const MODES = ['gerade', 'handgemalt', 'strichliste'];

    public static function response(string $mode, string $color, int $count): Response
    {
        // the document root is web/ only in the repo, the image has it at /var/www/html (see View::asset)
        $root = ($_SERVER['DOCUMENT_ROOT'] ?? '') !== '' ? rtrim((string) $_SERVER['DOCUMENT_ROOT'], '/') : dirname(__DIR__) . '/web';
        $file = "{$root}/hangman/{$mode}/hm{$count}.gif";
        if (!in_array($mode, self::MODES, true) || preg_match('/^[0-9a-f]{6}$/', $color) !== 1 || !is_file($file)) {
            return new Response('', 404);
        }
        $gif = (string) hex2bin(str_replace('ff6600', strtolower($color), bin2hex((string) file_get_contents($file))));
        return new Response($gif, 200, ['Content-Type' => 'image/gif', 'X-Content-Type-Options' => 'nosniff']);
    }
}

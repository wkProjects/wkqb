<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;

/** The public start page (/, /index.php, /start). */
final class StartController extends Controller
{
    /** @param array<string, string> $params */
    public function show(array $params): Response
    {
        return $this->page('start.html.twig');
    }
}

<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;

/** The public start page (/, /index.php, /start). */
final class StartController extends Controller
{
    public function show(): Response
    {
        return $this->page('start.html.twig');
    }
}

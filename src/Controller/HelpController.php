<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;

/** The public help pages (/hilfe): how chatters use the bot, and how managers set it up. */
final class HelpController extends Controller
{
    public function index(): Response
    {
        return $this->page('help/index.html.twig');
    }

    public function commands(): Response
    {
        return $this->page('help/befehle.html.twig');
    }

    public function games(): Response
    {
        return $this->page('help/spiele.html.twig');
    }

    public function points(): Response
    {
        return $this->page('help/punkte.html.twig');
    }

    public function setup(): Response
    {
        return $this->page('help/einrichten.html.twig');
    }
}

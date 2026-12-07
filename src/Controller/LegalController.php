<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Symfony\Component\HttpFoundation\Response;

/** The static legal pages: imprint, privacy policy and terms of use. */
final class LegalController extends Controller
{
    public function impressum(): Response
    {
        return $this->page('legal/impressum.html.twig');
    }

    public function datenschutz(): Response
    {
        return $this->page('legal/datenschutz.html.twig');
    }

    public function nutzungsbedingungen(): Response
    {
        return $this->page('legal/nutzungsbedingungen.html.twig');
    }
}

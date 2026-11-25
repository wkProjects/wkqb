<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;

/** The static legal pages: imprint, privacy policy and terms of use. */
final class LegalController extends Controller
{
    /** @param array<string, string> $params */
    public function impressum(array $params): Response
    {
        return $this->page('legal/impressum.html.twig');
    }

    /** @param array<string, string> $params */
    public function datenschutz(array $params): Response
    {
        return $this->page('legal/datenschutz.html.twig');
    }

    /** @param array<string, string> $params */
    public function nutzungsbedingungen(array $params): Response
    {
        return $this->page('legal/nutzungsbedingungen.html.twig');
    }
}

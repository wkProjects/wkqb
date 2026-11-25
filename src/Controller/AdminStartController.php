<?php

declare(strict_types=1);

namespace Wkqb\Controller;

use Wkqb\Http\Response;

/** /admin/start: the start page of the logged-in area. */
final class AdminStartController extends Controller
{
    /** @param array<string, string> $params */
    public function show(array $params): Response
    {
        return $this->page('admin/start.html.twig');
    }
}

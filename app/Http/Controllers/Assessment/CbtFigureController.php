<?php

namespace App\Http\Controllers\Assessment;

use App\Http\Controllers\Controller;
use App\Models\File;
use App\Services\Assessment\PrivateFigures;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * One picture a question text carries, served to whoever can read the question that cites it.
 *
 * The signature is the whole authorisation check: only a boundary that already handed out the question text
 * could mint this URL, and it expires. The session still has to be present, so a leaked link buys a stranger
 * nothing, and the stored media type plus `nosniff` keeps the browser from reading a figure as a script.
 */
final class CbtFigureController extends Controller
{
    public function __invoke(File $file, PrivateFigures $figures): StreamedResponse
    {
        return $figures->inline($file);
    }
}

<?php

namespace App\Services\Content;

use App\Support\Content\ContentException;

/** Someone else saved or published the page after this copy was opened. */
class StaleDraft extends ContentException
{
    public function __construct()
    {
        parent::__construct('This page changed after you opened it. Reload it, then make your change again.');
    }
}

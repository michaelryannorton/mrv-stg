<?php

namespace App\Services\Emails;

/** Someone else changed the wording, or it was changed in another window, after this copy was opened. */
class StaleWording extends \RuntimeException
{
    public function __construct()
    {
        parent::__construct('This email changed after you opened it, here or in another window. Copy what you need, reload the page and make your change again.');
    }
}

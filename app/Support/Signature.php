<?php

namespace App\Support;

/**
 * The signatory's signature image, drawn above the signature line on certificates.
 * It is personal data, so it is never served at a public URL: the admin page and the PDF embed it.
 * Keep the real file in a private pack or upload it in Admin → Settings, never in a public repository.
 */
class Signature extends Logo
{
    public const MAX_KB = 1024;

    public const TYPES = ['svg', 'png'];

    protected const KEY = 'signature';

    public function url(): ?string
    {
        return null;
    }
}

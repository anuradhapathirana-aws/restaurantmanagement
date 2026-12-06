<?php

namespace App\Core\Licensing;

enum LicenceState: string
{
    /** The file is present and its signature matches the IT company's public key. */
    case Valid = 'valid';

    /** There is no licence file. */
    case Missing = 'missing';

    /** The file is present but unreadable, tampered with, or signed by another key. */
    case Invalid = 'invalid';
}

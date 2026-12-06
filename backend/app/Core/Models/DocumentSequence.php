<?php

namespace App\Core\Models;

/** Take numbers only through App\Core\Numbering\Actions\TakeNumber. */
class DocumentSequence extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'padding' => 'integer',
            'next_number' => 'integer',
        ];
    }
}

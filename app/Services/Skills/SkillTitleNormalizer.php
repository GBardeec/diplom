<?php

namespace App\Services\Skills;

class SkillTitleNormalizer
{
    public function normalize(string $title): string
    {
        $title = mb_strtolower(trim($title));
        $title = str_replace('1с', '1c', $title);
        $title = preg_replace('/[^a-zа-я0-9]+/u', ' ', $title) ?? '';

        return trim(preg_replace('/\s+/u', ' ', $title) ?? '');
    }
}

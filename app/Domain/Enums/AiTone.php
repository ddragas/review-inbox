<?php

declare(strict_types=1);

namespace App\Domain\Enums;

enum AiTone: string
{
    case Professional = 'professional';
    case Casual = 'casual';
    case Empathetic = 'empathetic';
    case Apologetic = 'apologetic';
    case Grateful = 'grateful';
    case Neutral = 'neutral';
}

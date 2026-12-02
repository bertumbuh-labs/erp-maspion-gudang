<?php

namespace App\Enums;

/**
 * Bentuk bahan baku (docs 03 bagian 4.5).
 */
enum MaterialForm: string
{
    case Circle = 'circle';
    case Coil = 'coil';
    case Sheet = 'sheet';
    case Rectangle = 'rectangle';
    case Oval = 'oval';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Circle => 'Circle',
            self::Coil => 'Coil',
            self::Sheet => 'Sheet (per kg)',
            self::Rectangle => 'Sheet (lembar persegi)',
            self::Oval => 'Oval',
            self::Other => 'Lainnya',
        };
    }

    public function usesDiameter(): bool
    {
        return $this === self::Circle;
    }

    public function usesWidth(): bool
    {
        return in_array($this, [self::Coil, self::Rectangle, self::Oval], true);
    }

    public function usesLength(): bool
    {
        return in_array($this, [self::Rectangle, self::Oval], true);
    }

    /** Hanya circle, rectangle, dan oval punya rumus berat per lembar. */
    public function hasWeightFormula(): bool
    {
        return in_array($this, [self::Circle, self::Rectangle, self::Oval], true);
    }
}

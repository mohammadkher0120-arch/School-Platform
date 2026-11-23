<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Typed reads of the school settings registered in config/school_settings.php.
 */
class SchoolSettings
{
    /**
     * The number of terms every academic year is planned with, or null while the setting is not initialized.
     */
    public function termsCount(): ?int
    {
        $definition = config('school_settings.terms_count');
        $setting = DB::table('public.school_settings')->where('key', $definition['key'])
            ->first(['value', ...array_keys($definition['metadata'])]);
        if ($setting === null) {
            return null;
        }

        foreach ($definition['metadata'] as $column => $expected) {
            if ($setting->{$column} !== $expected) {
                throw new RuntimeException('The terms count setting has unexpected metadata.');
            }
        }

        $value = $setting->value === null ? null : json_decode($setting->value);
        if ($value === null) {
            return null;
        }
        if (! is_int($value) || $value < $definition['min'] || $value > $definition['max']) {
            throw new RuntimeException('The terms count setting is out of range.');
        }

        return $value;
    }
}

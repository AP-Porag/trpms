<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Subscriber extends Model
{
    protected $fillable = [
        'name',
        'credentials',
        'title',
        'employer',
        'city',
        'state',
        'email',
        'phone',
        'linkedin',
        'extra_data',
        'source',
        'subscribed',
    ];

    protected $casts = [
        'extra_data' => 'array',
        'subscribed' => 'boolean',
    ];

    /**
     * Always store emails trimmed + lowercase (empty becomes null),
     * so duplicate checks can use a plain indexed lookup.
     */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: fn(?string $value) => self::normalizeEmail($value),
        );
    }

    public static function normalizeEmail(?string $email): ?string
    {
        $email = strtolower(trim((string) $email));

        return $email === '' ? null : $email;
    }
}

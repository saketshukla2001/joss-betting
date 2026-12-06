<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiCricketDelivery extends Model
{
    protected $table = 'cricket_api_deliveries';

    protected $fillable = [
        'event_key', 'innings', 'overs', 'balls', 'ended', 'runs', 'runs_raw', 'post', 'uncertain', 'fingerprint',
    ];

    protected function casts(): array
    {
        return [
            'runs' => 'integer',
            'uncertain' => 'boolean',
        ];
    }
}

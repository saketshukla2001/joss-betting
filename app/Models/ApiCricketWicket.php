<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ApiCricketWicket extends Model
{
    protected $table = 'cricket_api_wickets';

    protected $fillable = [
        'event_key', 'innings', 'fall', 'bowler', 'batsman', 'score', 'fingerprint',
    ];
}

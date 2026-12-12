<?php

namespace App\Construtor\Schema;

use App\Models\Model;

class DynamicExtModel extends Model
{
    protected $guarded = [];

    public static function forTable(string $table): self
    {
        $instance = new static;
        $instance->setTable($table);

        return $instance;
    }
}

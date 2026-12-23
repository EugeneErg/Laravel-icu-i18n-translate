<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Models;

use EugeneErg\LaravelIcuI18nTranslate\Models\Concerns\UsesTranslatorConnection;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int|null $group_id
 * @property int $id
 * @property string|null $note
 * @property int|null $parent_id
 * @property string|null $root_hash the hash of a file, null for its keys
 * @property string $value
 * @property string $value_hash
 */
final class PathModel extends Model
{
    use UsesTranslatorConnection;

    public $timestamps = false;

    protected $table = 'icu_i18n_paths';

    protected $guarded = ['id'];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id' => 'int',
        'value' => 'string',
        'value_hash' => 'string',
        'group_id' => 'int',
        'parent_id' => 'int',
        'root_hash' => 'string',
        'note' => 'string',
    ];
}

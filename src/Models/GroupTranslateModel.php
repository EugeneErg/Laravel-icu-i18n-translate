<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Models;

use EugeneErg\LaravelIcuI18nTranslate\Models\Concerns\UsesTranslatorConnection;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $group_id
 * @property string $key
 * @property int|null $source_id
 * @property int $translate_id
 */
final class GroupTranslateModel extends Model
{
    use UsesTranslatorConnection;

    public $timestamps = false;

    protected $table = 'icu_i18n_group_translates';

    protected $guarded = ['id'];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'group_id' => 'int',
        'translate_id' => 'int',
        'key' => 'string',
        'source_id' => 'int',
    ];
}

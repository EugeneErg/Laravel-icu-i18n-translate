<?php

declare(strict_types=1);

namespace EugeneErg\LaravelIcuI18nTranslate\Models;

use EugeneErg\LaravelIcuI18nTranslate\Models\Concerns\UsesTranslatorConnection;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $hash
 * @property int $id
 * @property string $locale
 * @property string $pattern
 */
final class TranslateModel extends Model
{
    use UsesTranslatorConnection;

    public $timestamps = false;

    protected $table = 'icu_i18n_translates';

    protected $guarded = ['id'];

    /**
     * @var array<string, string>
     */
    protected $casts = [
        'id' => 'int',
        'pattern' => 'string',
        'locale' => 'string',
    ];
}

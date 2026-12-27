<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A tenant-edited template in the sandboxed placeholder language (never Blade). One active per tenant and type.
 *
 * @property int $id
 * @property string $tenant_id
 * @property string $type
 * @property string $name
 * @property string $body
 * @property string|null $css
 * @property bool $is_active
 * @property int $version
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class DocumentTemplate extends Model
{
    protected $table = 'document_templates';

    protected $fillable = ['type', 'name', 'body', 'css', 'is_active'];

    protected $hidden = ['tenant_id'];

    protected $casts = ['is_active' => 'boolean', 'version' => 'integer'];
}

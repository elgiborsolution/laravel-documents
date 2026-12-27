<?php

declare(strict_types=1);

namespace ElgiborSolution\Documents\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Per-tenant letterhead. tenant_id '' = the row used when no tenant is resolved.
 *
 * @property int $id
 * @property string $tenant_id
 * @property string $name
 * @property string|null $address
 * @property string|null $npwp
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $logo_attachment_id
 * @property string|null $primary_color
 * @property string|null $footer
 * @property list<array{bank: string, account_number: string, account_name: string}>|null $bank_accounts
 * @property int $version
 */
class DocumentBranding extends Model
{
    protected $table = 'document_brandings';

    protected $fillable = ['name', 'address', 'npwp', 'phone', 'email', 'logo_attachment_id', 'primary_color', 'footer', 'bank_accounts'];

    protected $hidden = ['id'];

    protected $casts = ['bank_accounts' => 'array', 'version' => 'integer'];
}

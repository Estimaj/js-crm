<?php

namespace App\Models;

use Database\Factories\ClientFileFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A document kept with a Client, such as a consent form or a photo. The bytes
 * live on the private disk; removing one soft deletes this row and deletes
 * the stored file.
 */
class ClientFile extends Model
{
    /** @use HasFactory<ClientFileFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = ['client_id', 'original_name', 'storage_path', 'mime_type', 'size_bytes', 'uploaded_by'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}

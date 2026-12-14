<?php

namespace App\Policies;

use App\Models\DocumentVersion;
use App\Models\User;

class DocumentVersionPolicy
{
    public function view(User $user, DocumentVersion $version): bool
    {
        $document = $version->document;

        return $document !== null
            && $version->organization_id === $user->organization_id
            && $document->organization_id === $user->organization_id
            && $user->can('view', $document);
    }

    public function download(User $user, DocumentVersion $version): bool
    {
        $document = $version->document;

        return $document !== null
            && $version->organization_id === $user->organization_id
            && $document->organization_id === $user->organization_id
            && $user->can('download', $document);
    }

    public function create(User $user, DocumentVersion $version): bool
    {
        $document = $version->document;

        return $document !== null
            && $version->organization_id === $user->organization_id
            && $document->organization_id === $user->organization_id
            && $user->can('update', $document);
    }
}

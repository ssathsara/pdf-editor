<?php

namespace App\Policies;

use App\Enums\DocumentPermission;
use App\Models\Document;
use App\Models\User;
use App\Services\Access\DocumentAccessService;
use Illuminate\Auth\Access\Response;

/**
 * Thin adapter over DocumentAccessService. Users who cannot even view a
 * document get a 404, so the API never confirms that a document exists.
 */
class DocumentPolicy
{
    public function __construct(private readonly DocumentAccessService $access) {}

    public function create(User $user): bool
    {
        return $user->can('documents.create');
    }

    public function view(User $user, Document $document): Response
    {
        return $this->check($user, $document, DocumentPermission::View);
    }

    public function update(User $user, Document $document): Response
    {
        return $this->check($user, $document, DocumentPermission::Edit);
    }

    public function delete(User $user, Document $document): Response
    {
        return $this->check($user, $document, DocumentPermission::Delete);
    }

    public function restore(User $user, Document $document): Response
    {
        return $this->check($user, $document, DocumentPermission::Delete);
    }

    public function forceDelete(User $user, Document $document): Response
    {
        return $this->check($user, $document, DocumentPermission::Delete);
    }

    public function download(User $user, Document $document): Response
    {
        return $this->check($user, $document, DocumentPermission::Download);
    }

    public function share(User $user, Document $document): Response
    {
        return $this->check($user, $document, DocumentPermission::Share);
    }

    public function comment(User $user, Document $document): Response
    {
        return $this->check($user, $document, DocumentPermission::Comment);
    }

    public function sign(User $user, Document $document): Response
    {
        return $this->check($user, $document, DocumentPermission::Sign);
    }

    public function manageSignatures(User $user, Document $document): Response
    {
        return $this->check($user, $document, DocumentPermission::ManageSignatures);
    }

    public function manageWorkflows(User $user, Document $document): Response
    {
        return $this->check($user, $document, DocumentPermission::ManageWorkflows);
    }

    private function check(User $user, Document $document, DocumentPermission $permission): Response
    {
        $granted = $this->access->permissionsFor($user, $document);

        if (! in_array(DocumentPermission::View, $granted, true)) {
            return Response::denyAsNotFound();
        }

        return in_array($permission, $granted, true) ? Response::allow() : Response::deny();
    }
}

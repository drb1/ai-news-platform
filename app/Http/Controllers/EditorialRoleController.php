<?php

namespace App\Http\Controllers;

use App\Editorial\Access;
use App\Editorial\EditorialRoles;
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class EditorialRoleController
{
    public function store(Request $request, Access $access, EditorialRoles $roles)
    {
        $access->requireOwner();
        return $this->save($request, $roles, null);
    }

    public function update(Request $request, string $role, Access $access, EditorialRoles $roles)
    {
        $access->requireOwner();
        return $this->save($request, $roles, $role);
    }

    private function save(Request $request, EditorialRoles $roles, ?string $role)
    {
        $data = $request->validate(['name' => 'required|string|max:100', 'permissions' => 'required|array|min:1|max:15',
            'permissions.*' => ['required','string','distinct', Rule::in(array_keys(EditorialRoles::PERMISSIONS))]]);
        $roles->save(app(CurrentSite::class)->id(), $role, $data['name'], $data['permissions']);
        return redirect()->route('editorial.staff')->with('notice', 'Newsroom role saved. Permissions apply to all assigned members.');
    }

    public function destroy(Request $request, string $role, Access $access, EditorialRoles $roles)
    {
        $access->requireOwner();
        $request->validate(['confirmed' => 'accepted']);
        $roles->delete(app(CurrentSite::class)->id(), $role);
        return redirect()->route('editorial.staff')->with('notice', 'Unused newsroom role removed.');
    }
}

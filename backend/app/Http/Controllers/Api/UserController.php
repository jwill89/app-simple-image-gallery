<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\UserUpdateRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use App\OpenApi\ProblemJson;
use OpenApi\Spec as OAS;

/**
 * Accounts, for admins: who has one, who is an admin, a new password for
 * someone who lost theirs, and removing an account. There is always at least
 * one admin: the last one can't be demoted or deleted. No admin can demote or
 * delete themselves; another admin does that if it is wanted.
 */
final class UserController extends Controller
{
    /**
     * GET /users — Every account, by username.
     */
    #[OAS\Operation\Get(
        path: '/users',
        operationId: 'listUsers',
        summary: 'List accounts',
        tags: ['Users'],
        security: [new OAS\Security\Requirement(scheme: 'sessionCookie')],
        responses: [
            new OAS\Response(response: 200, description: 'The accounts', content: new OAS\MediaType\Json(type: 'array', items: new OAS\Schema\Items(ref: '#/components/schemas/User'))),
            new OAS\Response(response: 403, description: 'Forbidden (not an admin)', content: new ProblemJson()),
        ],
    )]
    public function index(): AnonymousResourceCollection
    {
        return UserResource::collection(User::query()->orderBy('username')->get());
    }

    /**
     * PATCH /users/{userId} — Make an account an admin or not, or set its
     * password (which signs it out everywhere).
     */
    #[OAS\Operation\Patch(
        path: '/users/{userId}',
        operationId: 'updateUser',
        summary: 'Change an account',
        tags: ['Users'],
        security: [new OAS\Security\Requirement(scheme: 'sessionCookie')],
        parameters: [new OAS\Parameter(name: 'userId', in: 'path', required: true, schema: new OAS\Schema(type: 'integer'))],
        requestBody: new OAS\RequestBody(required: false, content: new OAS\MediaType\Json(ref: '#/components/schemas/UserUpdateBody')),
        responses: [
            new OAS\Response(response: 200, description: 'The account', content: new OAS\MediaType\Json(ref: '#/components/schemas/User')),
            new OAS\Response(response: 403, description: 'Forbidden (not an admin), OwnAdminRole (an admin can\'t remove their own admin role)', content: new ProblemJson()),
            new OAS\Response(response: 404, description: 'UserNotFound', content: new ProblemJson()),
            new OAS\Response(response: 409, description: 'LastAdmin', content: new ProblemJson()),
            new OAS\Response(response: 422, description: 'InvalidInput, WeakPassword', content: new ProblemJson()),
        ],
    )]
    public function update(UserUpdateRequest $request, User $user): UserResource
    {
        if ($request->has('isAdmin') && !$request->boolean('isAdmin')) {
            if ($user->isLastAdmin()) {
                throw new ApiException('LastAdmin', 409, 'The last admin can\'t stop being one. Make another admin first.');
            }
            if ($user->is($request->user())) {
                throw new ApiException('OwnAdminRole', 403, 'You can\'t remove your own admin role. Ask another admin to do it.');
            }
        }

        if ($request->has('isAdmin')) {
            $user->is_admin = $request->boolean('isAdmin');
        }
        $user->save();
        if ($request->has('password')) {
            $user->setNewPassword($request->string('password')->toString());
        }
        Log::info('Account changed by an admin', ['user_id' => $user->id, 'by' => $request->user()?->getAuthIdentifier()]);

        return new UserResource($user);
    }

    /**
     * DELETE /users/{userId} — Delete an account, with its lists, blocked
     * tags and saved searches.
     */
    #[OAS\Operation\Delete(
        path: '/users/{userId}',
        operationId: 'deleteUser',
        summary: 'Delete an account',
        tags: ['Users'],
        security: [new OAS\Security\Requirement(scheme: 'sessionCookie')],
        parameters: [new OAS\Parameter(name: 'userId', in: 'path', required: true, schema: new OAS\Schema(type: 'integer'))],
        responses: [
            new OAS\Response(response: 204, description: 'Deleted'),
            new OAS\Response(response: 403, description: 'Forbidden (not an admin), OwnAdminAccount (an admin can\'t delete their own account)', content: new ProblemJson()),
            new OAS\Response(response: 404, description: 'UserNotFound', content: new ProblemJson()),
            new OAS\Response(response: 409, description: 'LastAdmin', content: new ProblemJson()),
        ],
    )]
    public function destroy(Request $request, User $user): Response
    {
        if ($user->isLastAdmin()) {
            throw new ApiException('LastAdmin', 409, 'The last admin account can\'t be deleted. Make another admin first.');
        }
        if ($user->is($request->user())) {
            throw new ApiException('OwnAdminAccount', 403, 'You can\'t delete your own account while you are an admin. Ask another admin to remove your admin role first.');
        }

        // Its sessions end with it: they name an account that no longer exists.
        $user->delete();
        Log::info('Account deleted by an admin', ['user_id' => $user->id, 'by' => $request->user()?->getAuthIdentifier()]);

        return response()->noContent();
    }
}

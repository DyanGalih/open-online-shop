<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\TeamService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AuthShowRegisterController extends Controller
{
    public function __invoke(Request $request, TeamService $teamService): Response
    {
        $invitation = null;

        if ($code = $request->query('invitation')) {
            $invitationModel = $teamService->findInvitationByCode((string) $code);
            if ($invitationModel) {
                $invitation = [
                    'code' => $code,
                    'teamName' => $invitationModel->team->name,
                ];
            }
        }

        return Inertia::render('auth/register', [
            'teamInvitation' => $invitation,
        ]);
    }
}

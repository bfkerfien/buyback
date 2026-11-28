<?php

namespace App\Http\Controllers;

use App\Models\EveCharacter;
use App\Services\Eve\CharacterMail;
use Illuminate\Http\Request;
use Illuminate\View\View;

class EveMailController extends Controller
{
    public function index(Request $request, CharacterMail $mail): View
    {
        $character = $this->mailCharacter($request);
        if (!$character) {
            $mailbox = [
                'status' => 'missing_character',
                'message' => 'Link My Eve Online to this Buyback account to open its mailbox.',
                'mails' => [],
                'page' => 1,
                'pages' => 1,
            ];
            $message = null;

            return view('eve-mail.index', compact('character', 'mailbox', 'message'));
        }

        $page = max(1, min(10000, (int) $request->query('page', 1)));
        $mailbox = $mail->headers($character, $page);
        $message = null;

        if ($mailbox['status'] === 'ready' && $request->filled('message')) {
            $message = $mail->message($character, max(1, (int) $request->query('message')));
        } elseif ($mailbox['status'] !== 'ready') {
            $message = ['status' => $mailbox['status'], 'message' => $mailbox['message'], 'mail' => null];
        }

        return view('eve-mail.index', compact('character', 'mailbox', 'message'));
    }

    public function show(Request $request, int $mailId, CharacterMail $mail): View
    {
        $request->query->set('message', (string) $mailId);
        return $this->index($request, $mail);
    }

    private function mailCharacter(Request $request): ?EveCharacter
    {
        return $request->user()->characters()
            ->where('eve_character_id', (int) config('services.eve.mail_character_id'))
            ->first();
    }
}

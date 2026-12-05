<?php

namespace App\Http\Controllers;

use App\Assistant\AssistantModel;
use App\Assistant\AssistantUnavailable;
use App\Assistant\FileContext;
use App\Models\FileAssistantMessage;
use App\Models\LoanFile;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Per-reviewer, per-file Q&A that answers only from the open loan file. */
class FileAssistantController extends Controller
{
    private function authorizeFile(Request $r, LoanFile $file): void
    {
        Gate::authorize('view', $file);
        // The page sends the company the user is working in. A file from any other company is never answered,
        // even if the user also belongs to that company or guessed the id.
        $org = $r->input('organization_id', $r->query('organization_id'));
        abort_unless($org !== null && (int) $org === (int) $file->organization_id, 404);
    }

    private function thread(Request $r, LoanFile $file)
    {
        return FileAssistantMessage::where('organization_id', $file->organization_id)->where('loan_file_id', $file->id)->where('user_id', $r->user()->id);
    }

    private function present(FileAssistantMessage $m): array
    {
        return ['id' => $m->id, 'role' => $m->role, 'content' => $m->content, 'citations' => $m->citations ?? [], 'in_scope' => $m->in_scope, 'created_at' => $m->created_at];
    }

    public function index(Request $r, LoanFile $file)
    {
        $this->authorizeFile($r, $file);
        $rows = $this->thread($r, $file)->orderByDesc('id')->limit(100)->get()->reverse()->values();

        return response()->json(['messages' => $rows->map(fn ($m) => $this->present($m)), 'limits' => ['per_user_hour' => (int) config('assistant.per_user_hour')]])->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $r, LoanFile $file, FileContext $context, AssistantModel $model)
    {
        $this->authorizeFile($r, $file);
        $d = $r->validate(['message' => 'required|string|min:2|max:1000', 'organization_id' => 'required|integer']);
        $question = trim($d['message']);
        $history = $this->thread($r, $file)->orderByDesc('id')->limit((int) config('assistant.history_turns', 20))->get(['role', 'content'])->reverse()->map(fn ($m) => ['role' => $m->role, 'content' => $m->content])->values()->all();
        try {
            $answer = $model->answer($context->build($r->user(), $file), $history, $question);
        } catch (AssistantUnavailable $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }
        $base = ['organization_id' => $file->organization_id, 'loan_file_id' => $file->id, 'user_id' => $r->user()->id];
        $q = FileAssistantMessage::create($base + ['role' => 'user', 'content' => $question, 'in_scope' => $answer['in_scope']]);
        $a = FileAssistantMessage::create($base + ['role' => 'assistant', 'content' => $answer['answer'], 'citations' => $answer['citations'], 'in_scope' => $answer['in_scope'], 'usage' => $answer['usage'] ?? null]);
        Audit::record('assistant.asked', $file->organization_id, $file->id, ['in_scope' => $answer['in_scope']], 'internal');

        return response()->json(['question' => $this->present($q), 'answer' => $this->present($a)], 201);
    }

    public function clear(Request $r, LoanFile $file)
    {
        $this->authorizeFile($r, $file);
        $n = $this->thread($r, $file)->delete();

        return response()->json(['deleted' => $n]);
    }
}

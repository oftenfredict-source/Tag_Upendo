<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Services\AnnouncementSmsService;
use Illuminate\Http\Request;

class AnnouncementController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();

        if ($user->hasPermission('announcements')) {
            $announcements = Announcement::with('author')
                ->latest('published_at')
                ->latest('id')
                ->paginate(15);

            return view('announcements.index', compact('announcements'));
        }

        $announcements = Announcement::with('author')
            ->visibleTo($user)
            ->latest('published_at')
            ->latest('id')
            ->paginate(15);

        return view('announcements.feed', compact('announcements'));
    }

    public function store(Request $request, AnnouncementSmsService $announcementSms)
    {
        $this->authorizeStaff();

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'body' => 'required|string|max:5000',
            'audience' => 'required|in:all,members,staff',
            'priority' => 'required|in:normal,important',
            'starts_at' => 'nullable|date',
            'expires_at' => 'nullable|date|after_or_equal:starts_at',
            'is_published' => 'nullable|boolean',
            'send_sms' => 'nullable|boolean',
        ]);

        $announcement = Announcement::create([
            'user_id' => auth()->id(),
            'title' => $validated['title'],
            'body' => $validated['body'],
            'audience' => $validated['audience'],
            'priority' => $validated['priority'],
            'starts_at' => $validated['starts_at'] ?? null,
            'expires_at' => $validated['expires_at'] ?? null,
            'is_published' => $request->boolean('is_published', true),
            'published_at' => $request->boolean('is_published', true) ? now() : null,
        ]);

        $message = __('Announcement published successfully.');

        if ($request->boolean('send_sms')) {
            $message = $this->appendSmsResult($message, $announcementSms->send($announcement));
        }

        return redirect()
            ->route('announcements.index')
            ->with('success', $message);
    }

    public function update(Request $request, Announcement $announcement, AnnouncementSmsService $announcementSms)
    {
        $this->authorizeStaff();

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'body' => 'required|string|max:5000',
            'audience' => 'required|in:all,members,staff',
            'priority' => 'required|in:normal,important',
            'starts_at' => 'nullable|date',
            'expires_at' => 'nullable|date|after_or_equal:starts_at',
            'is_published' => 'nullable|boolean',
            'send_sms' => 'nullable|boolean',
        ]);

        $wasPublished = $announcement->is_published;
        $isPublished = $request->boolean('is_published');

        $announcement->update([
            'title' => $validated['title'],
            'body' => $validated['body'],
            'audience' => $validated['audience'],
            'priority' => $validated['priority'],
            'starts_at' => $validated['starts_at'] ?? null,
            'expires_at' => $validated['expires_at'] ?? null,
            'is_published' => $isPublished,
            'published_at' => $isPublished && ! $wasPublished ? now() : $announcement->published_at,
        ]);

        $message = __('Announcement updated successfully.');

        if ($request->boolean('send_sms')) {
            $message = $this->appendSmsResult($message, $announcementSms->send($announcement->fresh()));
        }

        return redirect()
            ->route('announcements.index')
            ->with('success', $message);
    }

    public function destroy(Announcement $announcement)
    {
        $this->authorizeStaff();

        $announcement->delete();

        return redirect()
            ->route('announcements.index')
            ->with('success', __('Announcement deleted successfully.'));
    }

    /**
     * @param  array{sent: int, failed: int, skipped: bool, error: ?string}  $result
     */
    protected function appendSmsResult(string $message, array $result): string
    {
        if ($result['sent'] > 0) {
            $message .= ' '.__('SMS sent to :count people.', ['count' => $result['sent']]);
            if ($result['failed'] > 0) {
                $message .= ' '.__(':count failed.', ['count' => $result['failed']]);
            }

            return $message;
        }

        return $message.' '.($result['error'] ?? __('SMS could not be sent.'));
    }

    protected function authorizeStaff(): void
    {
        if (! auth()->user()?->hasPermission('announcements')) {
            abort(403, __('You do not have permission to access this page.'));
        }
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Source;
use App\Models\Subscriber;
use App\Utils\GlobalConstant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Models\Event;
use Carbon\Carbon;

class IntakeController extends Controller
{
    // Shown as "Source" on the lead page
    private const LEAD_SOURCE_NAME = 'Website';

    // leads.current_openings is a varchar(255)
    private const CURRENT_OPENINGS_MAX = 255;

    /**
     * Website signup form => Subscriber
     */
    public function subscriber(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'credentials' => ['nullable', 'string', 'max:255'],
            'title' => ['nullable', 'string', 'max:255'],
            'employer' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:255'],
            'linkedin' => ['nullable', 'string', 'max:255'],
            'source' => ['required', 'string', 'in:website_signup'],
        ]);

        $email = Subscriber::normalizeEmail($data['email'] ?? null);

        $subscriber = $email === null
            ? null
            : Subscriber::where('email', $email)->oldest('id')->first();

        if ($subscriber) {
            // Only fill what is still empty. Existing values and the original source stay.
            $missing = collect($data)
                ->except(['email', 'source'])
                ->filter(fn($value, $field) => filled($value) && blank($subscriber->{$field}))
                ->all();

            $subscriber->update([...$missing, 'subscribed' => true]);
        } else {
            $subscriber = Subscriber::create([...$data, 'subscribed' => true]);
        }

        return response()->json(['ok' => true, 'id' => $subscriber->id]);
    }

    /**
     * Website contact form (company inquiry) => Lead + email Contact
     */
    public function lead(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'company' => ['nullable', 'string', 'max:255'],
            'roles' => ['nullable', 'string', 'max:5000'],
            'source' => ['nullable', 'string', 'max:255'], // accepted, but the lead is always labelled "Website"
        ]);

        $roles = $data['roles'] ?? null;
        $rolesFit = Str::length((string) $roles) <= self::CURRENT_OPENINGS_MAX;

        // All or nothing: never leave a lead without its contact or note
        $lead = DB::transaction(function () use ($data, $roles, $rolesFit) {
            $lead = Lead::create([
                'name' => $data['name'],
                'company_name' => $data['company'] ?? $data['name'],
                'status' => GlobalConstant::STATUS_ACTIVE,
                'source_id' => Source::firstOrCreate(['name' => self::LEAD_SOURCE_NAME])->id,
                'current_openings' => $rolesFit
                    ? $roles
                    : Str::limit($roles, self::CURRENT_OPENINGS_MAX - 3),
            ]);

            if (! empty($data['email'])) {
                $lead->contacts()->create([
                    'name' => $data['name'],
                    'type' => 'Email',
                    'contact' => $data['email'],
                ]);
            }

            // Too long for the column: keep the full text as a note
            if (! $rolesFit) {
                $lead->notes()->create(['note' => $roles]);
            }

            return $lead;
        });

        return response()->json(['ok' => true, 'id' => $lead->id]);
    }
    /**
     * Website booking => "meeting" Event on the Business Timeline
     */
    public function meeting(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'start_at' => ['required', 'date'],
            // https only: the timeline opens this link when the event is clicked
            'join_url' => ['nullable', 'string', 'url:https', 'max:2048'],
            'description' => ['nullable', 'string', 'max:5000'],
        ]);

        // events.start_at holds UTC, so convert whatever offset was sent
        $startAt = Carbon::parse($data['start_at'])->utc();
        $joinUrl = $data['join_url'] ?? null;

        // There is no bookings table here, so the ID comes from the booking itself. The same
        // booking sent twice updates one event instead of breaking the unique index.
        $event = Event::updateOrCreate(
            [
                'type' => GlobalConstant::EVENT_TYPE_MEETING,
                'entity_type' => GlobalConstant::EVENT_ENTITY_BOOKING,
                'entity_id' => $this->bookingId($joinUrl ?? $startAt->toIso8601String() . '|' . $data['title']),
            ],
            [
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'meeting_link' => $joinUrl,
                'start_at' => $startAt,
                'color' => GlobalConstant::EVENT_COLOR_MEETING,
                'status' => GlobalConstant::EVENT_STATUS_UPCOMING,
            ]
        );

        return response()->json(['ok' => true, 'id' => $event->id]);
    }

    /**
     * 13 hex digits = 52 bits: fits the bigint column and stays exact in JavaScript.
     */
    private function bookingId(string $key): int
    {
        return (int) hexdec(substr(hash('sha256', $key), 0, 13));
    }
}

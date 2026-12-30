<?php

namespace App\Http\Controllers\Admin\Subscriber;

use App\Http\Controllers\Controller;
use App\Models\Subscriber;
use App\Services\Subscriber\SubscriberService;
use Illuminate\Http\Request;
use Inertia\Inertia;

class SubscriberController extends Controller
{
    protected SubscriberService $subscriberService;

    public function __construct(SubscriberService $subscriberService)
    {
        $this->subscriberService = $subscriberService;
    }

    public function index(Request $request)
    {
        return Inertia::render('admin/subscriber/index', $this->subscriberService->list($request));
    }

    public function create()
    {
        return Inertia::render('admin/subscriber/create');
    }

    public function store(Request $request)
    {
        $this->subscriberService->create($request->validate($this->rules()));

        return redirect()
            ->route('subscribers.index')
            ->with('success', 'Subscriber created successfully.');
    }

    public function show(Subscriber $subscriber)
    {
        return Inertia::render('admin/subscriber/show', [
            'subscriber' => $subscriber,
        ]);
    }

    public function edit(Subscriber $subscriber)
    {
        return Inertia::render('admin/subscriber/edit', [
            'subscriber' => $subscriber,
        ]);
    }

    public function update(Request $request, $id)
    {
        $this->subscriberService->update($id, $request->validate($this->rules()));

        return redirect()
            ->route('subscribers.index')
            ->with('success', 'Subscriber updated successfully.');
    }

    public function destroy($id)
    {
        $this->subscriberService->delete($id);

        return redirect()->back()->with('success', 'Subscriber deleted successfully.');
    }

    public function importCsv(Request $request)
    {
        $request->validate([
            // "txt" also covers files detected as text/plain
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $result = $this->subscriberService->importFromCsv($request->file('file'));

        return redirect()
            ->back()
            ->with('success', "Import finished: {$result['imported']} subscriber(s) imported.")
            ->with('importResult', $result);
    }

    public function exportCsv(Request $request)
    {
        // No "ids" at all means: export everything matching the current filter
        if (! $request->has('ids')) {
            return $this->subscriberService->exportToCsv($request);
        }

        // Accepts ids[]=1&ids[]=2 and ids=1,2. The page sends the second form, because PHP
        // silently cuts an array off after 1000 fields (max_input_vars).
        $ids = $request->input('ids');
        $ids = array_map('intval', array_filter(
            is_array($ids) ? $ids : explode(',', (string) $ids),
            fn($id) => is_scalar($id) && ctype_digit((string) $id)
        ));

        abort_if($ids === [], 422, 'No subscribers selected.');

        return $this->subscriberService->exportToCsv($request, $ids);
    }

    private function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'credentials' => ['nullable', 'string', 'max:255'],
            'title' => ['nullable', 'string', 'max:255'],
            'employer' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'state' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'linkedin' => ['nullable', 'string', 'max:255'],
            'subscribed' => ['required', 'boolean'],
        ];
    }
}

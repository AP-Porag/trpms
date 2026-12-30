<?php

namespace App\Services\Subscriber;

use App\Models\Subscriber;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use SplFileObject;
use SplTempFileObject;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubscriberService extends BaseService
{
    /**
     * CSV header (lowercase) => subscribers column.
     * Every other header is still kept in extra_data.
     */
    private const CSV_COLUMNS = [
        'name' => 'name',
        'credentials' => 'credentials',
        'title' => 'title',
        'employer' => 'employer',
        'city' => 'city',
        'state' => 'state',
        'linkedin' => 'linkedin',
        'email' => 'email',
        'email address' => 'email',
        'phone' => 'phone',
        'phone number' => 'phone',
    ];

    /**
     * Fixed export columns, always first and in this order.
     * Every extra_data key gets its own column after these.
     */
    private const EXPORT_COLUMNS = [
        'Name',
        'Credentials',
        'Title',
        'Employer',
        'City',
        'State',
        'Email',
        'Phone',
        'LinkedIn',
        'Subscribed',
        'Source',
        'Created At',
    ];

    public function __construct(Subscriber $subscriber)
    {
        parent::__construct($subscriber);
    }

    /**
     * List subscribers
     * Controller: index()
     */
    public function list(Request $request): array
    {
        $search = $request->input('search', '');
        $subscribed = $request->input('subscribed', 'all');
        $perPage = $request->input('perPage', 5);

        // extra_data is left out on purpose, the table does not need it
        $query = $this->filteredQuery($request)->select([
            'id',
            'name',
            'credentials',
            'title',
            'employer',
            'email',
            'phone',
            'source',
            'subscribed',
            'created_at',
        ]);

        // id is a tie-breaker, so rows with the same created_at keep a stable order across pages
        $subscribers = $query->latest()->latest('id')->paginate($perPage ?? 10);

        return [
            'subscribers' => $subscribers->items(),
            'meta' => pagination_meta($subscribers, 'Search by name, email, employer, title...'),
            'filters' => [
                'search' => $search,
                'subscribed' => $subscribed,
                'perPage' => $perPage,
            ],
        ];
    }

    /**
     * Search + subscribed filter, shared by the list and the CSV export
     */
    private function filteredQuery(Request $request): Builder
    {
        $search = $request->input('search', '');
        $subscribed = $request->input('subscribed', 'all');

        $query = Subscriber::query();

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('employer', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%");
            });
        }

        if ($subscribed === 'subscribed') {
            $query->where('subscribed', true);
        } elseif ($subscribed === 'unsubscribed') {
            $query->where('subscribed', false);
        }

        return $query;
    }

    /**
     * Download subscribers as CSV, newest first
     * Controller: exportCsv()
     *
     * $ids = the selected subscribers, or null for everything matching the filter.
     */
    public function exportToCsv(Request $request, ?array $ids = null): StreamedResponse
    {
        // whereIntegerInRaw has no placeholder limit, so a very long selection works too
        $query = $ids !== null
            ? Subscriber::query()->whereIntegerInRaw('id', $ids)
            : $this->filteredQuery($request);

        // The rows are read twice (keys first, then data). A subscriber added in between
        // could bring a key without a column, so both reads stop at the same id.
        $query->where('id', '<=', (int) $query->clone()->max('id'));

        $extraKeys = $this->extraDataKeys($query);
        $header = [...self::EXPORT_COLUMNS, ...$this->extraDataHeaders($extraKeys)];

        return response()->streamDownload(function () use ($query, $extraKeys, $header) {
            $output = fopen('php://output', 'w');

            fwrite($output, "\xEF\xBB\xBF"); // UTF-8 BOM, so Excel shows accents correctly
            $this->writeCsvRow($output, $header);

            foreach ($query->clone()->lazyByIdDesc(500) as $subscriber) {
                $this->writeCsvRow($output, $this->exportRow($subscriber, $extraKeys));
            }

            fclose($output);
        }, 'subscribers-' . now()->format('Y-m-d-His') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Every distinct extra_data key in the exported rows, in the order they first appear
     */
    private function extraDataKeys(Builder $query): array
    {
        $keys = [];

        $rows = $query->clone()->select(['id', 'extra_data'])->whereNotNull('extra_data')->lazyByIdDesc(500);

        foreach ($rows as $subscriber) {
            $keys += array_fill_keys(array_keys((array) $subscriber->extra_data), true);
        }

        return array_keys($keys);
    }

    /**
     * Imported rows also hold the original Name, Title... in extra_data. Those are exported
     * as "Name (original)", so no two columns in the file have the same name.
     */
    private function extraDataHeaders(array $extraKeys): array
    {
        $used = array_fill_keys(array_map(Str::lower(...), self::EXPORT_COLUMNS), true);
        $reserved = array_fill_keys(array_map(fn($key) => Str::lower((string) $key), $extraKeys), true);
        $headers = [];

        foreach ($extraKeys as $key) {
            $header = (string) $key;

            for ($n = 1; isset($used[Str::lower($header)]) || ($n > 1 && isset($reserved[Str::lower($header)])); $n++) {
                $header = $n === 1 ? "{$key} (original)" : "{$key} (original {$n})";
            }

            $used[Str::lower($header)] = true;
            $headers[] = $header;
        }

        return $headers;
    }

    private function exportRow(Subscriber $subscriber, array $extraKeys): array
    {
        $row = [
            $subscriber->name,
            $subscriber->credentials,
            $subscriber->title,
            $subscriber->employer,
            $subscriber->city,
            $subscriber->state,
            $subscriber->email,
            $subscriber->phone,
            $subscriber->linkedin,
            $subscriber->subscribed ? 'Yes' : 'No',
            $subscriber->source,
            $subscriber->created_at?->format('Y-m-d H:i:s'),
        ];

        $extraData = (array) $subscriber->extra_data;

        foreach ($extraKeys as $key) {
            $row[] = $extraData[$key] ?? '';
        }

        return $row;
    }

    /**
     * The empty escape character matches the import, so an exported file reads back the same
     */
    private function writeCsvRow($output, array $cells): void
    {
        fputcsv($output, array_map($this->csvCell(...), $cells), ',', '"', '');
    }

    /**
     * Text that Excel would run as a formula gets a leading ' (website visitors can type
     * anything into a form). Plain numbers and phones such as -5 or +1 555-0100 stay as they are.
     */
    private function csvCell(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? 'Yes' : 'No';
        }

        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        }

        $value = (string) $value;
        $isFormula = preg_match('/^[=@\t\r]/', $value) || preg_match('/^[+\-](?![\d\s().\-]*$)/', $value);

        return $isFormula ? "'" . $value : $value;
    }

    /**
     * Create subscriber (manual form)
     * Controller: store()
     */
    public function create(array $data): Subscriber
    {
        $this->ensureEmailIsNotTaken($data['email'] ?? null);

        return Subscriber::create([
            ...$this->coreFields($data),
            'source' => 'manual',
        ]);
    }

    /**
     * Update subscriber (source and extra_data are never touched here)
     * Controller: update()
     */
    public function update($id, array $data): Subscriber
    {
        $subscriber = Subscriber::findOrFail($id);

        // Only check when the email changes, so an existing duplicate can still be edited
        if (Subscriber::normalizeEmail($data['email'] ?? null) !== $subscriber->email) {
            $this->ensureEmailIsNotTaken($data['email'] ?? null, $subscriber->id);
        }

        $subscriber->update($this->coreFields($data));

        return $subscriber;
    }

    /**
     * Delete subscriber
     * Controller: destroy()
     */
    public function delete(int $id): bool
    {
        return $this->model->findOrFail($id)->delete();
    }

    /**
     * Import subscribers from a CSV file
     * Controller: importCsv()
     *
     * Row numbers in the result match the rows seen in Excel (header = row 1).
     */
    public function importFromCsv(UploadedFile $file): array
    {
        $csv = $this->openCsvAsUtf8($file);

        [$headers, $rowNumber] = $this->readCsvHeaders($csv);
        $columnMap = $this->mapCsvColumns($headers);

        if (! in_array('name', $columnMap, true)) {
            throw ValidationException::withMessages([
                'file' => 'No "Name" column was found in the header row of this file.',
            ]);
        }

        $result = [
            'imported' => 0,
            'duplicates' => [], // row numbers
            'invalid' => [],    // [row, reason]
            'shortened' => [],  // row numbers
        ];

        // All or nothing: an unexpected error must not leave a half imported file
        DB::transaction(function () use ($csv, $headers, $columnMap, $rowNumber, &$result) {
            [$knownEmails, $knownPeople] = $this->existingSubscriberKeys();

            while (($cells = $this->nextCsvRow($csv)) !== null) {
                $rowNumber++;

                if ($this->isEmptyCsvRow($cells)) {
                    continue;
                }

                [$data, $shortened] = $this->coreFieldsFromCsvRow($cells, $columnMap);

                if (! isset($data['name'])) {
                    $result['invalid'][] = ['row' => $rowNumber, 'reason' => 'Name is missing'];

                    continue;
                }

                $email = Subscriber::normalizeEmail($data['email'] ?? null);

                if ($email !== null && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $result['invalid'][] = [
                        'row' => $rowNumber,
                        'reason' => 'Invalid email: ' . Str::limit($email, 80),
                    ];

                    continue;
                }

                // Match on email when there is one, otherwise on name + employer
                $person = $this->personKey($data['name'], $data['employer'] ?? null);
                $isDuplicate = $email !== null ? isset($knownEmails[$email]) : isset($knownPeople[$person]);

                if ($isDuplicate) {
                    $result['duplicates'][] = $rowNumber;

                    continue;
                }

                Subscriber::create([
                    ...$data,
                    'extra_data' => $this->fullCsvRow($headers, $cells),
                    'source' => 'csv_import',
                    'subscribed' => true,
                ]);

                // Remember this row too, so duplicates inside the same file are caught
                if ($email !== null) {
                    $knownEmails[$email] = true;
                }
                $knownPeople[$person] = true;

                $result['imported']++;

                if ($shortened) {
                    $result['shortened'][] = $rowNumber;
                }
            }
        });

        return $result;
    }

    /**
     * Excel often saves CSV as Windows-1252, so convert to UTF-8 before parsing
     */
    private function openCsvAsUtf8(UploadedFile $file): SplFileObject
    {
        $content = $file->getContent();

        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3); // UTF-8 BOM
        }

        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $csv = new SplTempFileObject;
        $csv->fwrite($content);
        $csv->rewind();

        return $csv;
    }

    /**
     * Next CSV record, or null at the end of the file.
     * The empty escape character makes a backslash plain text, as Excel writes it.
     */
    private function nextCsvRow(SplFileObject $csv): ?array
    {
        if ($csv->eof()) {
            return null;
        }

        return $csv->fgetcsv(',', '"', '') ?: null;
    }

    private function isEmptyCsvRow(array $cells): bool
    {
        foreach ($cells as $cell) {
            if (Str::squish((string) $cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Returns the header names and the row number they were found on.
     * Blank and repeated headers get their own name, so no column overwrites another.
     */
    private function readCsvHeaders(SplFileObject $csv): array
    {
        $rowNumber = 0;

        do {
            $cells = $this->nextCsvRow($csv);
            $rowNumber++;

            if ($cells === null) {
                throw ValidationException::withMessages(['file' => 'This file is empty.']);
            }
        } while ($this->isEmptyCsvRow($cells));

        $headers = [];

        foreach ($cells as $index => $cell) {
            $base = trim((string) $cell) === '' ? 'Column ' . ($index + 1) : trim($cell);
            $header = $base;

            for ($n = 2; in_array($header, $headers, true); $n++) {
                $header = "{$base} ({$n})";
            }

            $headers[$index] = $header;
        }

        return [$headers, $rowNumber];
    }

    /**
     * Column position => subscribers column, matched by header name
     */
    private function mapCsvColumns(array $headers): array
    {
        $map = [];

        foreach ($headers as $index => $header) {
            $key = Str::lower(Str::squish($header));

            if (isset(self::CSV_COLUMNS[$key])) {
                $map[$index] = self::CSV_COLUMNS[$key];
            }
        }

        return $map;
    }

    /**
     * Returns the mapped fields and whether any value was cut to fit its 255 character column.
     * The uncut value always stays in extra_data.
     */
    private function coreFieldsFromCsvRow(array $cells, array $columnMap): array
    {
        $data = [];
        $shortened = false;

        foreach ($columnMap as $index => $field) {
            $value = Str::squish((string) ($cells[$index] ?? ''));

            // With both "Email" and "Email Address", the first one that has a value wins
            if ($value === '' || isset($data[$field])) {
                continue;
            }

            $shortened = $shortened || mb_strlen($value) > 255;
            $data[$field] = mb_substr($value, 0, 255);
        }

        return [$data, $shortened];
    }

    /**
     * The entire original row: every header => its value as it is in the file
     */
    private function fullCsvRow(array $headers, array $cells): array
    {
        $row = [];

        foreach ($headers as $index => $header) {
            $row[$header] = $cells[$index] ?? '';
        }

        // Cells beyond the last header
        foreach (array_slice($cells, count($headers), null, true) as $index => $cell) {
            if (trim((string) $cell) !== '') {
                $row['Extra column ' . ($index + 1)] = $cell;
            }
        }

        return $row;
    }

    /**
     * Emails and name + employer pairs already in the table, as lookup keys
     */
    private function existingSubscriberKeys(): array
    {
        $emails = [];
        $people = [];

        foreach (Subscriber::query()->toBase()->select(['name', 'employer', 'email'])->cursor() as $row) {
            $email = Subscriber::normalizeEmail($row->email);

            if ($email !== null) {
                $emails[$email] = true;
            }

            $people[$this->personKey($row->name, $row->employer)] = true;
        }

        return [$emails, $people];
    }

    private function personKey(string $name, ?string $employer): string
    {
        return Str::lower(Str::squish($name) . '|' . Str::squish((string) $employer));
    }

    private function coreFields(array $data): array
    {
        return [
            'name' => $data['name'],
            'credentials' => $data['credentials'] ?? null,
            'title' => $data['title'] ?? null,
            'employer' => $data['employer'] ?? null,
            'city' => $data['city'] ?? null,
            'state' => $data['state'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'linkedin' => $data['linkedin'] ?? null,
            'subscribed' => $data['subscribed'],
        ];
    }

    /**
     * Dedup in code: empty emails are always allowed
     */
    private function ensureEmailIsNotTaken(?string $email, ?int $ignoreId = null): void
    {
        $email = Subscriber::normalizeEmail($email);

        if ($email === null) {
            return;
        }

        $exists = Subscriber::where('email', $email)
            ->when($ignoreId, fn($q) => $q->where('id', '!=', $ignoreId))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'email' => 'A subscriber with this email already exists.',
            ]);
        }
    }
}

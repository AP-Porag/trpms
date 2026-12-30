import DataTable from '@/components/common/DataTable';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select';
import { usePersistentSelection } from '@/hooks/use-persistent-selection';
import AppLayout from '@/layouts/app-layout';
import { Head, router, usePage } from '@inertiajs/react';
import { Download, Plus, Upload, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';

const breadcrumbs = [
    {
        title: 'Subscribers',
        href: '/subscribers',
    },
];

type ImportResult = {
    imported: number;
    duplicates: number[];
    invalid: { row: number; reason: string }[];
    shortened: number[];
};

export default function Index({ subscribers, meta, filters: initialFilters }: any) {
    const { flash, auth, csrf_token: csrfToken } = usePage().props as any;

    useEffect(() => {
        if (flash?.success) {
            toast.success(flash.success);
        }
        // Kept in state, because flash is gone after the next search or page change
        if (flash?.importResult) {
            setImportResult(flash.importResult);
        }
    }, [flash]);

    const [importResult, setImportResult] = useState<ImportResult | null>(null);
    const [importOpen, setImportOpen] = useState(false);
    const [importFile, setImportFile] = useState<File | null>(null);
    const [importError, setImportError] = useState('');
    const [importing, setImporting] = useState(false);

    const [filters, setFilters] = useState({
        search: initialFilters.search || '',
        subscribed: initialFilters.subscribed || 'all',
        perPage: initialFilters.perPage || 5,
        page: meta.current_page || 1,
    });

    useEffect(() => {
        // Push new filters to URL and reload data
        router.get(route('subscribers.index'), filters, {
            preserveState: true,
            replace: true,
            preserveScroll: true,
        });
    }, [filters.search, filters.subscribed, filters.perPage, filters.page]);

    // Selected ids stay selected across pagination, search and other pages
    const selection = usePersistentSelection(`subscribers.selected.${auth?.user?.id}`);
    // "Select all N matching this filter": the server applies the filter, no ids are sent
    const [allMatching, setAllMatching] = useState(false);

    const pageIds: number[] = subscribers.map((row: any) => row.id);
    const pageSelected = pageIds.length > 0 && pageIds.every((id) => selection.has(id));
    const selectedCount = allMatching ? meta.total : selection.ids.length;

    const clearSelection = () => {
        selection.clear();
        setAllMatching(false);
    };

    const handleExport = () => {
        if (allMatching) {
            // initialFilters is the filter behind the rows and the total on screen
            window.location.href = route('subscribers.export', {
                search: initialFilters.search || '',
                subscribed: initialFilters.subscribed || 'all',
            });
            return;
        }

        // A normal form post, because a long id list does not fit in a URL
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = route('subscribers.export');

        Object.entries({ _token: csrfToken, ids: selection.ids.join(',') }).forEach(([name, value]) => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = name;
            input.value = value;
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
        form.remove();
    };

    const handleImportOpenChange = (open: boolean) => {
        if (importing) return;

        setImportOpen(open);
        setImportFile(null);
        setImportError('');
    };

    const handleImport = () => {
        if (!importFile) {
            setImportError('Please choose a CSV file.');
            return;
        }

        setImportError('');

        router.post(
            route('subscribers.import'),
            { file: importFile },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setImporting(true),
                onSuccess: () => {
                    setImportOpen(false);
                    setImportFile(null);
                    // Newest first, so the imported rows are on page 1
                    setFilters((prev) => ({ ...prev, page: 1 }));
                },
                onError: (errors) => {
                    setImportError(errors.file || 'Import failed.');
                    toast.error('Import failed');
                },
                onFinish: () => setImporting(false),
            },
        );
    };

    const columns = [
        {
            key: 'select',
            label: (
                <Checkbox
                    aria-label="Select all rows on this page"
                    checked={allMatching || pageSelected}
                    disabled={allMatching || pageIds.length === 0}
                    onCheckedChange={(checked) => selection.toggle(pageIds, checked === true)}
                />
            ),
            render: (row: any) => (
                <Checkbox
                    aria-label={`Select ${row.name}`}
                    checked={allMatching || selection.has(row.id)}
                    disabled={allMatching}
                    onCheckedChange={(checked) => selection.toggle([row.id], checked === true)}
                />
            ),
        },
        {
            key: 'name',
            label: 'Name',
            render: (row: any) => (
                <span>
                    {row.name}
                    {row.credentials && <span className="text-gray-500">, {row.credentials}</span>}
                </span>
            ),
        },
        { key: 'title', label: 'Title' },
        { key: 'employer', label: 'Employer' },
        {
            key: 'email',
            label: 'Email',
            render: (row: any) => <span className="block w-48 truncate">{row.email}</span>,
        },
        { key: 'phone', label: 'Phone' },
        {
            key: 'subscribed',
            label: 'Subscribed',
            render: (row: any) => (
                <span
                    className={`rounded px-2 py-1 text-xs font-medium ${row.subscribed ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800'}`}
                >
                    {row.subscribed ? 'Subscribed' : 'Unsubscribed'}
                </span>
            ),
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Subscribers" />
            <div className="p-4">
                <div className="my-4 flex items-center justify-between">
                    <h1 className="text-2xl font-bold">Subscribers</h1>
                    <div className="flex items-center gap-2">
                        <Button variant="outline" onClick={handleExport} disabled={selectedCount === 0} className="cursor-pointer">
                            <Download className="mr-2" /> Export CSV
                        </Button>
                        <Button variant="outline" onClick={() => handleImportOpenChange(true)} className="cursor-pointer">
                            <Upload className="mr-2" /> Import CSV
                        </Button>
                        <Button
                            onClick={() => router.visit(route('subscribers.create'))}
                            className="cursor-pointer bg-black text-white hover:bg-gray-800"
                        >
                            <Plus className="mr-2" /> Add Subscriber
                        </Button>
                    </div>
                </div>

                {importResult && (
                    <div className="mb-4 rounded-xl border bg-white p-4 text-sm text-black shadow">
                        <div className="mb-2 flex items-center justify-between">
                            <h2 className="font-semibold">Import result</h2>
                            <button type="button" aria-label="Close import result" onClick={() => setImportResult(null)} className="cursor-pointer">
                                <X className="h-4 w-4" />
                            </button>
                        </div>
                        <div className="max-h-60 space-y-2 overflow-y-auto">
                            <p className="text-green-700">Imported: {importResult.imported}</p>
                            <div>
                                <p className="text-yellow-700">Skipped (duplicate): {importResult.duplicates.length}</p>
                                {importResult.duplicates.length > 0 && (
                                    <p className="break-words text-gray-600">Rows: {importResult.duplicates.join(', ')}</p>
                                )}
                            </div>
                            <div>
                                <p className="text-red-700">Skipped (invalid): {importResult.invalid.length}</p>
                                {importResult.invalid.map((item) => (
                                    <p key={item.row} className="break-words text-gray-600">
                                        Row {item.row}: {item.reason}
                                    </p>
                                ))}
                            </div>
                            {importResult.shortened.length > 0 && (
                                <p className="break-words text-gray-600">
                                    Imported, but a value over 255 characters was shortened (full value is in extra_data). Rows:{' '}
                                    {importResult.shortened.join(', ')}
                                </p>
                            )}
                        </div>
                    </div>
                )}

                {/* DataTable's built-in status filter is Active/Inactive only, so this one lives here */}
                <div className="mb-4 flex flex-wrap items-center justify-between gap-3">
                    <div className="flex flex-wrap items-center gap-3 text-sm">
                        <span aria-live="polite">{allMatching ? `All ${meta.total} matching this filter selected` : `${selectedCount} selected`}</span>
                        {(allMatching || selectedCount > 0) && (
                            <button type="button" onClick={clearSelection} className="cursor-pointer underline">
                                Clear
                            </button>
                        )}
                        {!allMatching && meta.total > 0 && (
                            <button type="button" onClick={() => setAllMatching(true)} className="cursor-pointer text-blue-600 underline">
                                Select all {meta.total} matching this filter
                            </button>
                        )}
                    </div>
                    <Select value={filters.subscribed} onValueChange={(value) => setFilters({ ...filters, subscribed: value, page: 1 })}>
                        <SelectTrigger className="w-[180px]">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Subscribers</SelectItem>
                            <SelectItem value="subscribed">Subscribed</SelectItem>
                            <SelectItem value="unsubscribed">Unsubscribed</SelectItem>
                        </SelectContent>
                    </Select>
                </div>

                <DataTable
                    data={subscribers}
                    columns={columns}
                    meta={{
                        from: meta.from,
                        to: meta.to,
                        total: meta.total,
                        current_page: meta.current_page,
                        last_page: meta.last_page,
                        searchPlaceholderText: meta.searchPlaceholderText,
                    }}
                    actions={{
                        view: true,
                        edit: true,
                        delete: true,
                        search_filter: true,
                        status_filter: false,
                        per_page_filter: true,
                    }}
                    baseRoute="subscribers"
                    filters={filters}
                    onFilterChange={setFilters}
                />
            </div>

            <Dialog open={importOpen} onOpenChange={handleImportOpenChange}>
                <DialogContent>
                    <DialogHeader>
                        <DialogTitle>Import CSV</DialogTitle>
                        <DialogDescription>
                            These columns are matched by header name: Name (required), Credentials, Title, Employer, City, State, LinkedIn, Email /
                            Email Address, Phone / Phone Number. Every column of each imported row is also kept in extra_data, nothing is dropped.
                        </DialogDescription>
                    </DialogHeader>

                    <div>
                        <Input
                            type="file"
                            accept=".csv,.txt"
                            aria-label="CSV file"
                            disabled={importing}
                            onChange={(e) => {
                                setImportFile(e.target.files?.[0] ?? null);
                                setImportError('');
                            }}
                        />
                        <p className="mt-1 text-xs text-gray-500">.csv or .txt, up to 5 MB</p>
                        {importError && <p className="mt-1 text-sm text-red-500">{importError}</p>}
                    </div>

                    <DialogFooter>
                        <Button variant="outline" onClick={() => handleImportOpenChange(false)} disabled={importing}>
                            Cancel
                        </Button>
                        <Button onClick={handleImport} disabled={importing || !importFile}>
                            {importing ? 'Importing...' : 'Import'}
                        </Button>
                    </DialogFooter>
                </DialogContent>
            </Dialog>
        </AppLayout>
    );
}

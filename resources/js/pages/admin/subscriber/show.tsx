import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card';
import AppLayout from '@/layouts/app-layout';
import { Head } from '@inertiajs/react';

const sourceLabels: Record<string, string> = {
    manual: 'Manual',
    website_signup: 'Website Signup',
    contact_form: 'Contact Form',
    csv_import: 'CSV Import',
};

const formatValue = (value: unknown): string => {
    if (value === null || value === undefined || value === '') return '—';

    return typeof value === 'object' ? JSON.stringify(value) : String(value);
};

export default function Show({ subscriber }: any) {
    const breadcrumbs = [
        { title: 'Subscribers', href: '/subscribers' },
        { title: 'View Subscriber', href: `/subscribers/${subscriber.id}` },
    ];

    const details: [string, unknown][] = [
        ['Name', subscriber.name],
        ['Credentials', subscriber.credentials],
        ['Title', subscriber.title],
        ['Employer', subscriber.employer],
        ['City', subscriber.city],
        ['State', subscriber.state],
        ['Email', subscriber.email],
        ['Phone', subscriber.phone],
        ['LinkedIn', subscriber.linkedin],
        ['Source', sourceLabels[subscriber.source] || subscriber.source],
        ['Subscribed', subscriber.subscribed ? 'Yes' : 'No'],
        ['Created At', new Date(subscriber.created_at).toLocaleString()],
    ];

    const extraFields = Object.entries(subscriber.extra_data || {});

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Subscriber Details" />

            <div className="grid items-start gap-4 p-4 lg:grid-cols-2">
                {/* ================= SUBSCRIBER INFORMATION ================= */}
                <Card className="rounded-xl">
                    <CardHeader>
                        <CardTitle>Subscriber Information</CardTitle>
                    </CardHeader>

                    <CardContent className="space-y-4">
                        {details.map(([label, value]) => (
                            <div key={label}>
                                <p className="text-sm font-semibold">{label}</p>
                                <p className="text-sm break-words text-gray-600">{formatValue(value)}</p>
                            </div>
                        ))}
                    </CardContent>
                </Card>

                {/* ================= ADDITIONAL IMPORTED FIELDS ================= */}
                {extraFields.length > 0 && (
                    <Card className="rounded-xl">
                        <CardHeader>
                            <CardTitle>Additional imported fields</CardTitle>
                        </CardHeader>

                        <CardContent className="space-y-4">
                            {extraFields.map(([key, value]) => (
                                <div key={key}>
                                    <p className="text-sm font-semibold break-words">{key}</p>
                                    <p className="text-sm break-words text-gray-600">{formatValue(value)}</p>
                                </div>
                            ))}
                        </CardContent>
                    </Card>
                )}
            </div>
        </AppLayout>
    );
}

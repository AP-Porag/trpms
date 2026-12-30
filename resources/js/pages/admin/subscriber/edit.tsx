import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { zodResolver } from '@hookform/resolvers/zod';
import { Head, router } from '@inertiajs/react';
import { RotateCw } from 'lucide-react';
import { Controller, useForm } from 'react-hook-form';
import { toast } from 'sonner';
import { z } from 'zod';

/* ================= SCHEMA ================= */
const optionalText = z.string().trim().max(255, { message: 'Maximum 255 characters.' });

const subscriberSchema = z.object({
    name: z.string().trim().min(1, { message: 'Name is required!' }).max(255, { message: 'Maximum 255 characters.' }),
    credentials: optionalText,
    title: optionalText,
    employer: optionalText,
    city: optionalText,
    state: optionalText,
    email: optionalText.email({ message: 'Enter a valid email address.' }).or(z.literal('')),
    phone: optionalText,
    linkedin: optionalText,
    subscribed: z.boolean(),
});

type SubscriberForm = z.infer<typeof subscriberSchema>;
type TextField = Exclude<keyof SubscriberForm, 'subscribed'>;

const fields: [TextField, string][] = [
    ['name', 'Name'],
    ['credentials', 'Credentials'],
    ['title', 'Title'],
    ['employer', 'Employer'],
    ['city', 'City'],
    ['state', 'State'],
    ['email', 'Email'],
    ['phone', 'Phone'],
    ['linkedin', 'LinkedIn'],
];

export default function Edit({ subscriber }: any) {
    const breadcrumbs = [
        { title: 'Subscribers', href: '/subscribers' },
        { title: 'Edit Subscriber', href: `/subscribers/${subscriber.id}/edit` },
    ];

    const {
        register,
        control,
        handleSubmit,
        setError,
        formState: { errors, isSubmitting },
    } = useForm<SubscriberForm>({
        resolver: zodResolver(subscriberSchema),
        defaultValues: {
            name: subscriber.name || '',
            credentials: subscriber.credentials || '',
            title: subscriber.title || '',
            employer: subscriber.employer || '',
            city: subscriber.city || '',
            state: subscriber.state || '',
            email: subscriber.email || '',
            phone: subscriber.phone || '',
            linkedin: subscriber.linkedin || '',
            subscribed: Boolean(subscriber.subscribed),
        },
    });

    /* ================= UPDATE ================= */
    const updateSubscriber = async (data: SubscriberForm) => {
        return new Promise<void>((resolve) => {
            router.put(route('subscribers.update', subscriber.id), data, {
                onError: (errs) => {
                    Object.keys(errs).forEach((k) => setError(k as keyof SubscriberForm, { message: errs[k] }));
                    toast.error('Please fix the errors in the form.');
                },
                onFinish: () => resolve(),
            });
        });
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Edit Subscriber" />

            <div className="flex flex-1 flex-col gap-4 rounded-xl p-4">
                <div className="rounded-xl border p-5">
                    <form onSubmit={handleSubmit(updateSubscriber)} noValidate>
                        <div className="mb-6 rounded-xl bg-white p-6 shadow dark:bg-gray-800">
                            <h2 className="mb-4 text-lg font-semibold">Subscriber Information</h2>

                            <div className="grid gap-4 md:grid-cols-2">
                                {fields.map(([f, l]) => (
                                    <div key={f} className="grid gap-2">
                                        <Label htmlFor={f}>{l}</Label>
                                        <Input id={f} {...register(f)} className={cn(errors[f] && 'border-red-500')} />
                                        {errors[f] && <span className="text-sm text-red-500">{errors[f].message}</span>}
                                    </div>
                                ))}
                            </div>

                            <div className="mt-6 flex items-center gap-2">
                                <Controller
                                    name="subscribed"
                                    control={control}
                                    render={({ field }) => (
                                        <Checkbox
                                            id="subscribed"
                                            checked={field.value}
                                            onCheckedChange={(checked) => field.onChange(checked === true)}
                                        />
                                    )}
                                />
                                <Label htmlFor="subscribed">Subscribed</Label>
                            </div>
                        </div>

                        <div className="flex justify-end">
                            <Button type="submit" disabled={isSubmitting} className="cursor-pointer">
                                {isSubmitting ? (
                                    <>
                                        <RotateCw className="mr-2 h-4 w-4 animate-spin" />
                                        Updating...
                                    </>
                                ) : (
                                    'Update Subscriber'
                                )}
                            </Button>
                        </div>
                    </form>
                </div>
            </div>
        </AppLayout>
    );
}

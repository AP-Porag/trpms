import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AppLayout from '@/layouts/app-layout';
import { cn } from '@/lib/utils';
import { zodResolver } from '@hookform/resolvers/zod';
import { Head, router } from '@inertiajs/react';
import { Check, RotateCw } from 'lucide-react';
import { FormEvent, useState } from 'react';
import { Controller, useForm } from 'react-hook-form';
import { toast } from 'sonner';
import { z } from 'zod';

const breadcrumbs = [
    { title: 'Subscribers', href: '/subscribers' },
    { title: 'Add Subscriber', href: '/subscribers/create' },
];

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

/* ================= STEPS ================= */
const steps: { title: string; fields: [TextField, string][] }[] = [
    {
        title: 'Identity',
        fields: [
            ['name', 'Name'],
            ['credentials', 'Credentials'],
            ['title', 'Title'],
        ],
    },
    {
        title: 'Company & Location',
        fields: [
            ['employer', 'Employer'],
            ['city', 'City'],
            ['state', 'State'],
        ],
    },
    {
        title: 'Contact',
        fields: [
            ['email', 'Email'],
            ['phone', 'Phone'],
            ['linkedin', 'LinkedIn'],
        ],
    },
    { title: 'Review & Subscribe', fields: [] },
];

export default function Create() {
    const [step, setStep] = useState(0);
    const isLastStep = step === steps.length - 1;

    const {
        register,
        control,
        handleSubmit,
        setError,
        trigger,
        getValues,
        formState: { errors, isSubmitting },
    } = useForm<SubscriberForm>({
        resolver: zodResolver(subscriberSchema),
        defaultValues: {
            name: '',
            credentials: '',
            title: '',
            employer: '',
            city: '',
            state: '',
            email: '',
            phone: '',
            linkedin: '',
            subscribed: true,
        },
    });

    const goNext = async () => {
        const isValid = await trigger(
            steps[step].fields.map(([field]) => field),
            { shouldFocus: true },
        );

        if (isValid) setStep(step + 1);
    };

    const saveSubscriber = async (data: SubscriberForm) => {
        return new Promise<void>((resolve) => {
            router.post(route('subscribers.store'), data, {
                onError: (errs) => {
                    Object.keys(errs).forEach((k) => setError(k as keyof SubscriberForm, { message: errs[k] }));

                    // Go back to the first step that has an error
                    const errorStep = steps.findIndex((s) => s.fields.some(([field]) => errs[field]));
                    if (errorStep !== -1) setStep(errorStep);

                    toast.error('Please fix the errors in the form.');
                },
                onFinish: () => resolve(),
            });
        });
    };

    // Next and Save both submit the form, only the last step actually saves
    const onSubmit = (e: FormEvent<HTMLFormElement>) => {
        if (isLastStep) {
            handleSubmit(saveSubscriber)(e);
            return;
        }

        e.preventDefault();
        goNext();
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Add Subscriber" />

            <div className="flex flex-1 flex-col gap-4 rounded-xl p-4">
                <div className="rounded-xl border p-5">
                    {/* ================= STEP INDICATOR ================= */}
                    <ol className="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        {steps.map((s, i) => (
                            <li
                                key={s.title}
                                aria-current={i === step ? 'step' : undefined}
                                className={cn('flex items-center gap-2 text-sm', i === step ? 'font-semibold' : 'text-gray-500')}
                            >
                                <span
                                    className={cn(
                                        'flex h-7 w-7 shrink-0 items-center justify-center rounded-full border text-xs',
                                        i <= step && 'border-black bg-black text-white',
                                    )}
                                >
                                    {i < step ? <Check className="h-4 w-4" /> : i + 1}
                                </span>
                                {s.title}
                            </li>
                        ))}
                    </ol>

                    <form onSubmit={onSubmit} noValidate>
                        <div className="mb-6 rounded-xl bg-white p-6 shadow dark:bg-gray-800">
                            <h2 className="mb-4 text-lg font-semibold">{steps[step].title}</h2>

                            {!isLastStep && (
                                <div className="grid gap-4 md:grid-cols-2">
                                    {steps[step].fields.map(([f, l]) => (
                                        <div key={f} className="grid gap-2">
                                            <Label htmlFor={f}>{l}</Label>
                                            <Input id={f} {...register(f)} className={cn(errors[f] && 'border-red-500')} />
                                            {errors[f] && <span className="text-sm text-red-500">{errors[f].message}</span>}
                                        </div>
                                    ))}
                                </div>
                            )}

                            {/* ================= REVIEW ================= */}
                            {isLastStep && (
                                <>
                                    <div className="grid gap-4 md:grid-cols-2">
                                        {steps
                                            .flatMap((s) => s.fields)
                                            .map(([f, l]) => (
                                                <div key={f}>
                                                    <p className="text-sm font-semibold">{l}</p>
                                                    <p className="text-sm break-words text-gray-600">{getValues(f) || '—'}</p>
                                                </div>
                                            ))}
                                    </div>

                                    <div className="mt-6 flex items-center gap-2 border-t pt-4">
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
                                </>
                            )}
                        </div>

                        <div className="flex justify-between">
                            <Button
                                type="button"
                                variant="outline"
                                disabled={step === 0 || isSubmitting}
                                onClick={() => setStep(step - 1)}
                                className="cursor-pointer"
                            >
                                Back
                            </Button>

                            {isLastStep ? (
                                <Button key="save" type="submit" disabled={isSubmitting} className="cursor-pointer">
                                    {isSubmitting ? (
                                        <>
                                            <RotateCw className="mr-2 h-4 w-4 animate-spin" />
                                            Processing...
                                        </>
                                    ) : (
                                        'Save Subscriber'
                                    )}
                                </Button>
                            ) : (
                                <Button key="next" type="submit" className="cursor-pointer">
                                    Next
                                </Button>
                            )}
                        </div>
                    </form>
                </div>
            </div>
        </AppLayout>
    );
}

import { Head, useForm } from '@inertiajs/react';
import { LoaderCircle } from 'lucide-react';
import { FormEventHandler } from 'react';

import InputError from '@/components/input-error';
import TextLink from '@/components/text-link';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import AuthLayout from '@/layouts/auth-layout';

type RegisterForm = {
    name: string;
    invite: string;
    password: string;
    password_confirmation: string;
};

interface RegisterProps {
    /** A usable invite from the link; the account is created for exactly this email. */
    invitation: { email: string; token: string } | null;
    /** The link had an invite that cannot be used. The reason is never shown. */
    invite_problem: boolean;
}

/** Registration is by invite link only (release prep R1). */
export default function Register({ invitation, invite_problem }: RegisterProps) {
    if (invitation === null) {
        return (
            <AuthLayout
                title={invite_problem ? 'This invite link cannot be used' : 'Bills is invite-only'}
                description={
                    invite_problem
                        ? 'It may have expired, been used already, or been replaced by a newer link. Ask the owner of this Bills for a new one.'
                        : 'To create an account, open the invite link you received from the owner of this Bills.'
                }
            >
                <Head title="Register" />
                <div className="text-muted-foreground text-center text-sm">
                    Already have an account? <TextLink href={route('login')}>Log in</TextLink>
                </div>
            </AuthLayout>
        );
    }

    return <InvitedRegistration invitation={invitation} />;
}

function InvitedRegistration({ invitation }: { invitation: { email: string; token: string } }) {
    const { data, setData, post, processing, errors, reset } = useForm<RegisterForm>({
        name: '',
        invite: invitation.token,
        password: '',
        password_confirmation: '',
    });

    const submit: FormEventHandler = (e) => {
        e.preventDefault();
        post(route('register'), {
            onFinish: () => reset('password', 'password_confirmation'),
        });
    };

    return (
        <AuthLayout title="Create your account" description="You were invited to Bills. Choose your name and a password.">
            <Head title="Register" />
            <form className="flex flex-col gap-6" onSubmit={submit}>
                {errors.invite && (
                    <div role="alert" className="border-destructive/50 text-destructive rounded-md border p-3 text-sm">
                        {errors.invite}
                    </div>
                )}

                <div className="grid gap-6">
                    <div className="grid gap-2">
                        <Label htmlFor="name">Name</Label>
                        <Input
                            id="name"
                            type="text"
                            required
                            autoFocus
                            tabIndex={1}
                            autoComplete="name"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            disabled={processing}
                            placeholder="Full name"
                        />
                        <InputError message={errors.name} className="mt-2" />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="email">Email address</Label>
                        {/* Fixed by the invite; the server ignores any email sent with the form. */}
                        <Input
                            id="email"
                            type="email"
                            readOnly
                            tabIndex={2}
                            autoComplete="email"
                            value={invitation.email}
                            aria-describedby="email-hint"
                        />
                        <p id="email-hint" className="text-muted-foreground text-xs">
                            This is the email the invite was made for. You will log in with it.
                        </p>
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="password">Password</Label>
                        <Input
                            id="password"
                            type="password"
                            required
                            tabIndex={3}
                            autoComplete="new-password"
                            value={data.password}
                            onChange={(e) => setData('password', e.target.value)}
                            disabled={processing}
                            placeholder="Password"
                        />
                        <InputError message={errors.password} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="password_confirmation">Confirm password</Label>
                        <Input
                            id="password_confirmation"
                            type="password"
                            required
                            tabIndex={4}
                            autoComplete="new-password"
                            value={data.password_confirmation}
                            onChange={(e) => setData('password_confirmation', e.target.value)}
                            disabled={processing}
                            placeholder="Confirm password"
                        />
                        <InputError message={errors.password_confirmation} />
                    </div>

                    <Button type="submit" className="mt-2 w-full" tabIndex={5} disabled={processing}>
                        {processing && <LoaderCircle className="h-4 w-4 animate-spin" />}
                        Create account
                    </Button>
                </div>

                <div className="text-muted-foreground text-center text-sm">
                    Already have an account?{' '}
                    <TextLink href={route('login')} tabIndex={6}>
                        Log in
                    </TextLink>
                </div>
            </form>
        </AuthLayout>
    );
}

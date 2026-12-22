import { Link } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import type { ComponentProps } from 'react';
import { logout } from '@/routes';

type Props = {
    title: string;
    subtitle?: string;
    /** Shows a back arrow instead of the logo. */
    back?: { href: ComponentProps<typeof Link>['href']; label: string };
};

export function DelegateHeader({ title, subtitle, back }: Props) {
    return (
        <header className="shrink-0 bg-navy text-white">
            <div className="mx-auto flex w-full max-w-6xl items-center gap-3 px-5 py-4">
                {back ? (
                    <Link
                        href={back.href}
                        aria-label={back.label}
                        className="-ml-2 flex size-11 shrink-0 items-center justify-center rounded-lg outline-none focus-visible:ring-2 focus-visible:ring-league"
                    >
                        <ChevronLeft className="size-6" />
                    </Link>
                ) : (
                    <img
                        src="/images/c-liga-logo-round.png"
                        alt="Malonogometna C-Liga"
                        className="size-11 shrink-0"
                    />
                )}
                <div className="min-w-0 flex-1">
                    <h1 className="truncate text-xl leading-6 font-bold">
                        {title}
                    </h1>
                    {subtitle && (
                        <p className="truncate text-sm text-navy-soft">
                            {subtitle}
                        </p>
                    )}
                </div>
                {!back && (
                    <Link
                        href={logout()}
                        as="button"
                        className="h-11 shrink-0 cursor-pointer rounded-lg px-3 font-semibold outline-none hover:bg-white/10 focus-visible:ring-2 focus-visible:ring-league"
                    >
                        Odjava
                    </Link>
                )}
            </div>
        </header>
    );
}

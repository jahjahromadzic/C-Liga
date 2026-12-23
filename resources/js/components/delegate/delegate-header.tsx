import { Link } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import type { ComponentProps } from 'react';

type Props = {
    title: string;
    subtitle?: string;
    back: { href: ComponentProps<typeof Link>['href']; label: string };
};

/** Header of every screen inside a tournament. */
export function DelegateHeader({ title, subtitle, back }: Props) {
    return (
        <header className="shrink-0 bg-coal text-white">
            <div className="mx-auto flex w-full max-w-7xl items-center gap-2 px-4 pt-3 pb-2.5 lg:px-8">
                <Link
                    href={back.href}
                    aria-label={back.label}
                    className="-ml-2.5 flex size-11 shrink-0 items-center justify-center rounded-full outline-none hover:bg-white/10 focus-visible:ring-2 focus-visible:ring-league"
                >
                    <ChevronLeft className="size-6" />
                </Link>
                <div className="min-w-0 flex-1">
                    <h1 className="truncate text-xl leading-6 font-extrabold">
                        {title}
                    </h1>
                    {subtitle && (
                        <p className="truncate text-sm text-white/75">
                            {subtitle}
                        </p>
                    )}
                </div>
            </div>
        </header>
    );
}

import { cn } from '@/lib/utils';
import { UsersRound } from 'lucide-react';
import { type Picture } from './types';

/** A group's cover picture, or a plain panel where it has none. The group's name is always beside it, so the picture is decorative. */
export function GroupPicture({ picture, sizes, className }: { picture: Picture | null; sizes: string; className?: string }) {
    if (!picture) {
        return (
            <div className={cn('bg-muted text-muted-foreground flex aspect-video w-full items-center justify-center', className)}>
                <UsersRound className="size-8" aria-hidden="true" />
            </div>
        );
    }

    return <img src={picture.src} srcSet={picture.srcSet} sizes={sizes} alt="" className={cn('aspect-video w-full object-cover', className)} />;
}

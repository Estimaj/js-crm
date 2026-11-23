import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { useInitials } from '@/hooks/use-initials';
import { type User } from '@/types';

export function UserAvatar({ user, className = 'size-8' }: { user: User; className?: string }) {
    const getInitials = useInitials();

    return (
        <Avatar className={`${className} overflow-hidden rounded-full`}>
            <AvatarImage src={user.avatar} alt={user.name} />
            <AvatarFallback className="bg-[#e8ded3] text-xs font-bold text-[#6a5041]">{getInitials(user.name)}</AvatarFallback>
        </Avatar>
    );
}

export function UserInfo({ user, showEmail = false }: { user: User; showEmail?: boolean }) {
    return (
        <>
            <UserAvatar user={user} />
            <div className="grid min-w-0 flex-1 text-left text-sm leading-tight">
                <span className="truncate font-medium">{user.name}</span>
                {showEmail && <span className="text-muted-foreground truncate text-xs">{user.email}</span>}
            </div>
        </>
    );
}

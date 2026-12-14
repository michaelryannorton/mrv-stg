export default function AppLogo() {
    return (
        <>
            {/* The site has no drawn mark: its initials stand in where the menu is folded to icons. */}
            <div
                aria-hidden="true"
                className="bg-sidebar-primary text-sidebar-primary-foreground flex aspect-square size-8 items-center justify-center rounded-md text-[10px] font-bold tracking-tight dark:text-black"
            >
                MRV
            </div>
            <div className="ml-1 grid flex-1 text-left text-sm">
                <span className="mb-0.5 truncate leading-none font-semibold">Mojave River Valley</span>
            </div>
        </>
    );
}

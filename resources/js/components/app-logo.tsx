import AppLogoIcon from './app-logo-icon';

export default function AppLogo() {
    return (
        <>
            <div className="bg-sidebar-primary text-sidebar-primary-foreground flex aspect-square size-8 shrink-0 items-center justify-center rounded-md">
                <AppLogoIcon className="size-5 fill-current text-white dark:text-black" />
            </div>
            <div className="flex flex-col text-left group-data-[collapsible=icon]:hidden">
                <div className="text-[13px] font-bold tracking-wide leading-tight text-white whitespace-nowrap">
                    GUNAJAYA MEDIA
                </div>
                <div className="text-[10px] font-medium tracking-[0.14em] text-slate-300 leading-tight">
                    INVENTORY KIT
                </div>
            </div>
        </>
    );
}

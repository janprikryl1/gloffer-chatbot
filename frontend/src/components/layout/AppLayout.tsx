import { useState, type FC } from "react"
import { Outlet } from "react-router"
import { Github } from "lucide-react"
import { Sidebar } from "@/components/layout/Sidebar.tsx"
import { LogoutButton } from "@/components/layout/LogoutButton.tsx"
import { StatusIndicator } from "@/components/layout/StatusIndicator.tsx"
import { ThemeToggle } from "@/components/ThemeToggle.tsx"
import { config } from "@/config.ts"
import { cn } from "@/lib/utils.ts"

const SIDEBAR_COLLAPSED_KEY = "sidebarCollapsed"

export const AppLayout: FC = () => {
  // The layout owns the state because the main column's padding follows it.
  const [isCollapsed, setIsCollapsed] = useState(
    () => localStorage.getItem(SIDEBAR_COLLAPSED_KEY) === "true"
  )

  const toggleCollapsed = () => {
    const next = !isCollapsed
    localStorage.setItem(SIDEBAR_COLLAPSED_KEY, String(next))
    setIsCollapsed(next)
  }

  return (
    <div className="min-h-screen bg-background">
      <Sidebar isCollapsed={isCollapsed} onToggleCollapsed={toggleCollapsed} />

      <div
        className={cn(
          "flex min-h-screen flex-col transition-[padding]",
          isCollapsed ? "lg:pl-20" : "lg:pl-64"
        )}
      >
        <header className="sticky top-0 z-30 flex h-14 items-center justify-end gap-2 border-b border-border bg-background/95 px-4 backdrop-blur-xs sm:px-6">
          <StatusIndicator />
          <ThemeToggle isCollapsed className="w-auto p-2 hover:bg-accent" />
          <LogoutButton />
        </header>

        <main className="flex-1 px-4 py-6 sm:px-6">
          <Outlet />
        </main>

        <footer className="flex flex-wrap items-center justify-between gap-2 border-t px-4 py-3 text-xs text-muted-foreground sm:px-6">
          <span>
            {config.appName} · ukázka chatbota nad produktovým katalogem
          </span>
          <a
            href={config.githubUrl}
            target="_blank"
            rel="noreferrer"
            className="flex items-center gap-1.5 hover:text-foreground"
          >
            <Github className="size-3.5" />
            Zdrojový kód
          </a>
        </footer>
      </div>
    </div>
  )
}

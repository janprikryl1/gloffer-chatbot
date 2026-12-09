import { useState, type FC } from "react"
import { NavLink } from "react-router"
import { Menu, MessageSquareText, PanelLeftClose, X } from "lucide-react"
import { Button } from "@/components/ui/button.tsx"
import { Separator } from "@/components/ui/separator.tsx"
import { navigation } from "@/components/layout/navigation.ts"
import { config } from "@/config.ts"
import { cn } from "@/lib/utils.ts"

type Props = {
  isCollapsed: boolean
  onToggleCollapsed: () => void
}

export const Sidebar: FC<Props> = ({ isCollapsed, onToggleCollapsed }) => {
  const [isMobileOpen, setIsMobileOpen] = useState(false)

  return (
    <>
      <Button
        variant="ghost"
        size="icon"
        className="fixed top-3 left-3 z-50 lg:hidden"
        onClick={() => setIsMobileOpen((open) => !open)}
        aria-label="Přepnout menu"
      >
        {isMobileOpen ? <X /> : <Menu />}
      </Button>

      <aside
        className={cn(
          "fixed inset-y-0 left-0 z-40 flex w-64 flex-col border-r border-sidebar-border bg-sidebar transition-[width,transform]",
          isCollapsed && "lg:w-20",
          isMobileOpen ? "translate-x-0" : "-translate-x-full lg:translate-x-0"
        )}
      >
        <div
          className={cn(
            "flex h-14 items-center gap-2 px-4",
            isCollapsed && "lg:justify-center lg:px-2"
          )}
        >
          <MessageSquareText
            className={cn(
              "size-5 shrink-0 text-primary",
              isCollapsed && "lg:hidden"
            )}
          />
          <span
            className={cn(
              "truncate text-sm font-semibold",
              isCollapsed && "lg:hidden"
            )}
          >
            {config.appName}
          </span>
          <Button
            variant="ghost"
            size="icon"
            className={cn(
              "ml-auto hidden lg:inline-flex",
              isCollapsed && "lg:ml-0"
            )}
            onClick={onToggleCollapsed}
            aria-label={isCollapsed ? "Rozbalit menu" : "Zabalit menu"}
          >
            <PanelLeftClose
              className={cn(
                "transition-transform",
                isCollapsed && "rotate-180"
              )}
            />
          </Button>
        </div>

        <Separator />

        <nav className="flex flex-1 flex-col gap-1 overflow-y-auto p-3">
          {navigation.map((item) => (
            <NavLink
              key={item.path}
              to={item.path}
              end={item.path === "/"}
              onClick={() => setIsMobileOpen(false)}
              title={isCollapsed ? item.label : undefined}
              className={({ isActive }) =>
                cn(
                  "flex items-center gap-2.5 rounded-lg px-3 py-2 text-sm transition-colors",
                  isCollapsed && "lg:justify-center lg:px-2",
                  isActive
                    ? "bg-sidebar-primary font-medium text-sidebar-primary-foreground"
                    : "text-sidebar-foreground/70 hover:bg-sidebar-accent hover:text-sidebar-accent-foreground"
                )
              }
            >
              <item.icon className="size-4 shrink-0" />
              <span className={cn("truncate", isCollapsed && "lg:hidden")}>
                {item.label}
              </span>
            </NavLink>
          ))}
        </nav>

        <div
          className={cn(
            "border-t border-sidebar-border p-4 text-xs text-muted-foreground",
            isCollapsed && "lg:hidden"
          )}
        >
          Ukázka chatbota nad produktovým katalogem.
        </div>
      </aside>

      {isMobileOpen && (
        <button
          type="button"
          aria-label="Zavřít menu"
          className="fixed inset-0 z-30 bg-black/50 lg:hidden"
          onClick={() => setIsMobileOpen(false)}
        />
      )}
    </>
  )
}

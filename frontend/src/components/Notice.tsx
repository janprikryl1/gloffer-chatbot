import type { FC, ReactNode } from "react"
import { AlertTriangle, Info } from "lucide-react"
import { cn } from "@/lib/utils.ts"

type Props = {
  tone?: "warning" | "error" | "info"
  children: ReactNode
  className?: string
}

export const Notice: FC<Props> = ({
  tone = "warning",
  children,
  className,
}) => {
  const Icon = tone === "info" ? Info : AlertTriangle
  return (
    <div
      className={cn(
        "flex items-start gap-2 rounded-lg border px-4 py-3 text-sm",
        tone === "error" &&
          "border-destructive/40 bg-destructive/10 text-destructive dark:text-red-400",
        tone === "warning" &&
          "border-amber-500/40 bg-amber-500/10 text-amber-800 dark:text-amber-300",
        tone === "info" && "border-border bg-muted/50 text-foreground",
        className
      )}
    >
      <Icon className="mt-0.5 size-4 shrink-0" />
      <div className="min-w-0 wrap-anywhere">{children}</div>
    </div>
  )
}

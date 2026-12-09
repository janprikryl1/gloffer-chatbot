import type { FC, ReactNode } from "react"

type Props = {
  title: string
  description?: ReactNode
  actions?: ReactNode
}

export const PageHeader: FC<Props> = ({ title, description, actions }) => (
  <div className="flex flex-wrap items-start justify-between gap-4">
    <div className="min-w-0 space-y-1">
      <h1 className="text-2xl font-semibold tracking-tight">{title}</h1>
      {description && (
        <p className="max-w-3xl text-sm text-muted-foreground">{description}</p>
      )}
    </div>
    {actions && <div className="flex items-center gap-2">{actions}</div>}
  </div>
)

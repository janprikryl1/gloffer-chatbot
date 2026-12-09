import type { FC } from "react"
import { Link } from "react-router"
import { Button } from "@/components/ui/button.tsx"

export const NotFoundPage: FC = () => (
  <div className="mx-auto flex max-w-md flex-col items-center gap-4 py-24 text-center">
    <h1 className="text-2xl font-semibold">Stránka neexistuje</h1>
    <p className="text-sm text-muted-foreground">
      Zkontrolujte adresu nebo se vraťte na úvod.
    </p>
    <Button asChild>
      <Link to="/">Na úvod</Link>
    </Button>
  </div>
)

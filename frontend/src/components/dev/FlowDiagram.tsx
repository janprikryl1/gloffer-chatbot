import type { FC } from "react"
import {
  ArrowDown,
  ArrowRight,
  Bot,
  Database,
  Globe,
  Server,
  Wrench,
} from "lucide-react"
import type { LucideIcon } from "lucide-react"

const steps: { icon: LucideIcon; title: string; text: string }[] = [
  { icon: Globe, title: "Zákazník", text: "napíše dotaz v chatu" },
  {
    icon: Server,
    title: "Backend (PHP)",
    text: "přidá historii a systémový prompt",
  },
  { icon: Bot, title: "Claude", text: "rozhodne, které nástroje zavolat" },
  {
    icon: Wrench,
    title: "Nástroje",
    text: "kategorie, filtry, hledání, detail, srovnání",
  },
  {
    icon: Database,
    title: "Katalog (MySQL)",
    text: "jen čtení, s časovým limitem",
  },
]

export const FlowDiagram: FC = () => (
  <div className="space-y-3">
    <ol className="flex flex-col items-stretch gap-2 md:flex-row md:items-center">
      {steps.map((step, index) => (
        <li key={step.title} className="contents">
          <div className="flex flex-1 items-start gap-2 rounded-lg border bg-card p-3">
            <step.icon className="mt-0.5 size-4 shrink-0 text-primary" />
            <div className="min-w-0">
              <div className="text-sm font-medium">{step.title}</div>
              <div className="text-xs text-muted-foreground">{step.text}</div>
            </div>
          </div>
          {index < steps.length - 1 && (
            <>
              <ArrowRight className="hidden size-4 shrink-0 text-muted-foreground md:block" />
              <ArrowDown className="mx-auto size-4 shrink-0 text-muted-foreground md:hidden" />
            </>
          )}
        </li>
      ))}
    </ol>
    <p className="text-xs text-muted-foreground">
      Claude může nástroje volat opakovaně (nejvýš v nastaveném počtu kol).
      Výsledky nástrojů se vracejí modelu, ten z nich sestaví odpověď a backend
      ji streamuje zpět po kouscích. Stejné nástroje nabízí MCP server na{" "}
      <code>/mcp</code>.
    </p>
  </div>
)

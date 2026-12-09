import type { FC } from "react"
import {
  Bar,
  BarChart,
  CartesianGrid,
  ResponsiveContainer,
  Tooltip,
  XAxis,
  YAxis,
} from "recharts"
import { format } from "date-fns"
import type { UsageDay } from "@/lib/types.ts"
import { formatCost } from "@/lib/format.ts"

type Props = {
  daily: UsageDay[]
  metric: "cost" | "questions"
}

const UsageChart: FC<Props> = ({ daily, metric }) => (
  <ResponsiveContainer width="100%" height={260}>
    <BarChart data={daily} margin={{ top: 8, right: 8, left: 0, bottom: 0 }}>
      <CartesianGrid vertical={false} stroke="var(--border)" />
      <XAxis
        dataKey="day"
        tickFormatter={(day: string) => format(new Date(day), "d. M.")}
        tick={{ fontSize: 11, fill: "var(--muted-foreground)" }}
        tickLine={false}
        axisLine={false}
        minTickGap={16}
      />
      <YAxis
        tick={{ fontSize: 11, fill: "var(--muted-foreground)" }}
        tickLine={false}
        axisLine={false}
        width={48}
        allowDecimals={metric === "cost"}
        tickFormatter={(value: number) =>
          metric === "cost" ? `$${value}` : String(value)
        }
      />
      <Tooltip
        cursor={{ fill: "var(--muted)" }}
        contentStyle={{
          background: "var(--popover)",
          border: "1px solid var(--border)",
          borderRadius: 8,
          fontSize: 12,
        }}
        labelFormatter={(day) => format(new Date(String(day)), "d. M. yyyy")}
        formatter={(value) =>
          metric === "cost"
            ? [formatCost(Number(value)), "Cena"]
            : [String(value), "Dotazy"]
        }
      />
      <Bar
        dataKey={metric}
        fill="var(--primary)"
        radius={[4, 4, 0, 0]}
        maxBarSize={32}
      />
    </BarChart>
  </ResponsiveContainer>
)

export default UsageChart

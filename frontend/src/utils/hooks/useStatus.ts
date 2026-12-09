import { useQuery } from "@tanstack/react-query"
import { api } from "@/lib/api.ts"

export const useStatus = () =>
  useQuery({
    queryKey: ["status"],
    queryFn: api.status,
    refetchInterval: 60_000,
  })

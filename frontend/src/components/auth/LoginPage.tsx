import { useState, type FC } from "react"
import { useMutation, useQueryClient } from "@tanstack/react-query"
import { Loader2, LockKeyhole } from "lucide-react"
import { Button } from "@/components/ui/button.tsx"
import {
  Card,
  CardContent,
  CardDescription,
  CardHeader,
  CardTitle,
} from "@/components/ui/card.tsx"
import { Input } from "@/components/ui/input.tsx"
import { Label } from "@/components/ui/label.tsx"
import { config } from "@/config.ts"
import { api, setAuthenticated } from "@/lib/api.ts"

export const LoginPage: FC = () => {
  const queryClient = useQueryClient()
  const [password, setPassword] = useState("")
  const login = useMutation({
    mutationFn: api.login,
    onSuccess: () => setAuthenticated(queryClient, true),
  })

  return (
    <div className="flex min-h-screen items-center justify-center bg-background p-4">
      <Card className="w-full max-w-sm">
        <CardHeader>
          <div className="mb-2 flex size-10 items-center justify-center rounded-full bg-primary/10 text-primary">
            <LockKeyhole className="size-5" />
          </div>
          <CardTitle>{config.appName}</CardTitle>
          <CardDescription>
            Ukázka je chráněná heslem. Zadejte ho pro vstup.
          </CardDescription>
        </CardHeader>
        <CardContent>
          <form
            className="space-y-4"
            onSubmit={(event) => {
              event.preventDefault()
              if (password) login.mutate(password)
            }}
          >
            <div className="space-y-1.5">
              <Label htmlFor="password" className="text-sm">
                Heslo
              </Label>
              <Input
                id="password"
                type="password"
                autoComplete="current-password"
                autoFocus
                value={password}
                onChange={(event) => setPassword(event.target.value)}
                aria-invalid={login.isError}
              />
              {login.isError && (
                <p className="text-xs text-destructive">
                  {login.error.message}
                </p>
              )}
            </div>
            <Button
              type="submit"
              className="w-full"
              disabled={!password || login.isPending}
            >
              {login.isPending && <Loader2 className="animate-spin" />}
              Přihlásit
            </Button>
          </form>
        </CardContent>
      </Card>
    </div>
  )
}

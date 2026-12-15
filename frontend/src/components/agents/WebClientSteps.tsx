import type { FC, ReactNode } from "react"
import { Step, StepText } from "@/components/agents/Steps.tsx"
import { Notice } from "@/components/Notice.tsx"

type WebStep = {
  title: string
  body: ReactNode
}

const HttpsRequirement: FC<{ endpoint: string }> = ({ endpoint }) =>
  endpoint.startsWith("https://") ? null : (
    <Notice tone="info">
      Stránka teď neběží na HTTPS, takže adresa <code>{endpoint}</code> v
      ukázce nebude fungovat. Otevřete aplikaci na veřejné HTTPS adrese a
      adresa se doplní sama.
    </Notice>
  )

const WebStepList: FC<{ steps: WebStep[] }> = ({ steps }) => (
  <ol className="space-y-6">
    {steps.map((step, index) => (
      <Step key={step.title} number={index + 1} title={step.title}>
        <StepText>{step.body}</StepText>
      </Step>
    ))}
  </ol>
)

export const ChatGptWebSteps: FC<{ endpoint: string }> = ({ endpoint }) => (
  <div className="space-y-4">
    <Notice tone="info">
      Web <code>chatgpt.com</code> podporuje u vlastních MCP serverů přihlášení
      přes <strong>OAuth</strong>. Tento server implementuje OAuth 2.0 s PKCE
      a dynamickou registrací klienta — při propojení se otevře přihlašovací
      stránka aplikace, kam zadáte heslo (<code>APP_PASSWORD</code>). Server
      musí běžet na veřejné HTTPS adrese (např. přes Cloudflare Tunnel).
    </Notice>
    <HttpsRequirement endpoint={endpoint} />
    <WebStepList
      steps={[
        {
          title: "Otevřete sekci Plugins",
          body: (
            <>
              Na webu <code>chatgpt.com</code> otevřete v levém menu sekci{" "}
              <strong>Plugins</strong> (případně v nastavení zapněte vývojářský
              režim / vlastní konektory).
            </>
          ),
        },
        {
          title: "Přidejte vlastní MCP server",
          body: (
            <>
              Vpravo nahoře klikněte na <strong>Add</strong> a zvolte přidání
              vlastního MCP serveru.
            </>
          ),
        },
        {
          title: "Vyplňte název a URL serveru",
          body: (
            <>
              Zadejte název (například <code>Gloffer</code>), nechte{" "}
              <strong>Server URL</strong> a vložte veřejnou HTTPS adresu MCP
              endpointu: <code>{endpoint}</code>.
            </>
          ),
        },
        {
          title: "Ponechte Authentication: OAuth",
          body: (
            <>
              V poli <strong>Authentication</strong> vyberte{" "}
              <strong>OAuth</strong>. ChatGPT si OAuth parametry načte
              automaticky z <code>/.well-known/oauth-authorization-server</code>{" "}
              a sám se zaregistruje (rozšířená nastavení není potřeba vyplňovat).
            </>
          ),
        },
        {
          title: "Potvrďte upozornění a vytvořte plugin",
          body: (
            <>
              Zaškrtněte <em>I understand and want to continue</em> a klikněte
              na <strong>Create as a plugin</strong>.
            </>
          ),
        },
        {
          title: "Přihlaste se heslem aplikace",
          body: (
            <>
              ChatGPT vás přesměruje na stránku <code>/oauth/authorize</code>{" "}
              tohoto serveru. Zadejte <code>APP_PASSWORD</code> a potvrďte{" "}
              <strong>Povolit přístup</strong>. Po přesměrování zpět jsou
              nástroje připravené k použití v chatu.
            </>
          ),
        },
      ]}
    />
  </div>
)

export const ClaudeWebSteps: FC<{ endpoint: string }> = ({ endpoint }) => (
  <div className="space-y-4">
    <Notice>
      Vlastní vzdálené konektory na <code>claude.ai</code> fungují na všech
      tarifech (Free je obvykle omezen na 1 vlastní konektor; v Team/Enterprise
      je může přednastavit správce). Webové rozhraní vyžaduje{" "}
      <strong>OAuth 2.1</strong> nebo veřejný server bez přihlášení a neumí
      poslat statickou hlavičku <code>Authorization: Bearer</code>. Tento server
      proto na webu bez OAuth brány nepřipojíte — s heslem použijte{" "}
      <strong>Claude Code</strong>, <strong>Claude Desktop</strong> nebo{" "}
      <strong>Claude API</strong>.
    </Notice>
    <HttpsRequirement endpoint={endpoint} />
    <WebStepList
      steps={[
        {
          title: "Otevřete konektory v nastavení",
          body: (
            <>
              Na webu <code>claude.ai</code> přejděte do{" "}
              <strong>Settings → Connectors</strong> (případně{" "}
              <em>Customize → Connectors</em>).
            </>
          ),
        },
        {
          title: "Přidejte vlastní konektor",
          body: (
            <>
              Klikněte na <strong>Add custom connector</strong>.
            </>
          ),
        },
        {
          title: "Vyplňte název a URL serveru",
          body: (
            <>
              Zadejte název (například <code>gloffer</code>) a veřejnou HTTPS
              adresu MCP endpointu: <code>{endpoint}</code>. Požadavky jdou z
              cloudu Anthropicu, takže adresa musí být veřejně dostupná.
            </>
          ),
        },
        {
          title: "Dokončete OAuth přihlášení",
          body: (
            <>
              Uložte konfiguraci. Pokud vzdálený server používá OAuth 2.1,
              otevře se okno pro přihlášení a autorizaci přístupu.
            </>
          ),
        },
        {
          title: "Povolte konektor v konverzaci",
          body: (
            <>
              V chatu klikněte na tlačítko <strong>+</strong> u pole pro zprávu a
              přepínačem konektor zapněte.
            </>
          ),
        },
      ]}
    />
  </div>
)

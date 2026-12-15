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
    <Notice>
      Vlastní MCP servery na webu <code>chatgpt.com</code> jsou dostupné pro
      tarify <strong>ChatGPT Business, Enterprise a Edu</strong> (ve firemním
      workspace musí mít uživatelé povolené vytváření pluginů s MCP). Webové
      rozhraní podporuje jen <strong>OAuth</strong> nebo{" "}
      <strong>přístup bez autentizace</strong> — statické heslo v hlavičce{" "}
      <code>Authorization: Bearer</code> poslat neumí, takže tento server se bez
      OAuth vrstvy přímo nepřipojí. Ochranu heslem kvůli tomu nevypínejte; pro
      vlastní OAuth server nebo napojení přes API (záložka OpenAI API) je postup
      níže.
    </Notice>
    <HttpsRequirement endpoint={endpoint} />
    <WebStepList
      steps={[
        {
          title: "Otevřete sekci Plugins",
          body: (
            <>
              Na webu <code>chatgpt.com</code> otevřete sekci{" "}
              <strong>Plugins</strong> (nebo správu aplikací ve svém
              workspace).
            </>
          ),
        },
        {
          title: "Zvolte přidání vlastního MCP serveru",
          body: (
            <>
              Klikněte na tlačítko <strong>+</strong> a vyberte{" "}
              <strong>Add custom MCP server</strong>.
            </>
          ),
        },
        {
          title: "Zadejte název a URL serveru",
          body: (
            <>
              Vyplňte název (například <code>gloffer</code>) a veřejnou HTTPS
              adresu MCP endpointu: <code>{endpoint}</code>. Server musí být
              dostupný přes HTTPS (podporuje SSE i Streamable HTTP).
            </>
          ),
        },
        {
          title: "Nastavte autentizaci",
          body: (
            <>
              Vyberte <strong>OAuth</strong> (pro servery s OAuth přihlášením)
              nebo <strong>No authentication</strong> (jen pokud máte vlastní
              veřejný server bez hesla).
            </>
          ),
        },
        {
          title: "Potvrďte upozornění a vytvořte plugin",
          body: (
            <>
              Potvrďte bezpečnostní upozornění (
              <em>I understand and want to continue</em>) a klikněte na{" "}
              <strong>Create as a plugin</strong>.
            </>
          ),
        },
        {
          title: "Nainstalujte plugin a použijte ho v chatu",
          body: (
            <>
              Vytvořený plugin nainstalujte a povolte ve svém seznamu. Nástroje
              pak můžete používat přímo v konverzacích.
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

export const GeminiWebSteps: FC<{ endpoint: string }> = ({ endpoint }) => (
  <div className="space-y-4">
    <Notice>
      Webové Gemini na <code>gemini.google.com</code> (i Gemini Enterprise)
      vyžaduje veřejné <strong>HTTPS</strong> a transport{" "}
      <strong>Streamable HTTP</strong> (starší SSE nepodporuje). Pro ověření
      používá <strong>OAuth 2.0</strong> (v Enterprise případně Google Cloud
      IAM) nebo přístup bez přihlášení — statické heslo v hlavičce{" "}
      <code>Authorization: Bearer</code> v rozhraní zadat nejde, takže tento
      server se bez OAuth vrstvy přímo nepřipojí.
    </Notice>
    <HttpsRequirement endpoint={endpoint} />
    <WebStepList
      steps={[
        {
          title: "Otevřete propojené aplikace",
          body: (
            <>
              Na webu <code>gemini.google.com</code> otevřete{" "}
              <strong>Settings</strong> a přejděte do sekce{" "}
              <strong>Connected Services</strong> nebo{" "}
              <strong>Custom apps</strong>.{" "}
              <span className="text-foreground/80">
                (V Gemini Enterprise se server přidává v Google Cloud Console →
                Gemini Enterprise → Data stores → Create data store → Custom MCP
                Server.)
              </span>
            </>
          ),
        },
        {
          title: "Přidejte vlastní aplikaci",
          body: (
            <>
              Klikněte na <strong>Add a custom app</strong> (nebo{" "}
              <strong>+ Custom</strong>).
            </>
          ),
        },
        {
          title: "Vložte URL MCP serveru",
          body: (
            <>
              Zadejte veřejnou HTTPS adresu MCP endpointu:{" "}
              <code>{endpoint}</code>.
            </>
          ),
        },
        {
          title: "Potvrďte bezpečnostní výzvu a OAuth",
          body: (
            <>
              Potvrďte bezpečnostní upozornění a případně dokončete OAuth 2.0
              přihlášení ke svému serveru.
            </>
          ),
        },
        {
          title: "Použijte nástroje v chatu",
          body: (
            <>
              V konverzaci se pak na katalog zeptejte přirozeně, případně
              připojenou službu zmiňte pomocí <code>@</code>.
            </>
          ),
        },
      ]}
    />
  </div>
)

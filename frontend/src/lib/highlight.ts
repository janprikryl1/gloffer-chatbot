import type { HighlighterCore } from "shiki/core"

export type CodeLanguage =
  "php" | "json" | "bash" | "typescript" | "markdown" | "nginx" | "text"

let highlighter: Promise<HighlighterCore> | null = null

// Fine-grained imports keep the bundle to the handful of grammars this site shows.
const loadHighlighter = () => {
  highlighter ??= Promise.all([
    import("shiki/core"),
    import("shiki/engine/javascript"),
  ]).then(([{ createHighlighterCore }, { createJavaScriptRegexEngine }]) =>
    createHighlighterCore({
      themes: [
        import("shiki/themes/github-light.mjs"),
        import("shiki/themes/github-dark.mjs"),
      ],
      langs: [
        import("shiki/langs/php.mjs"),
        import("shiki/langs/json.mjs"),
        import("shiki/langs/bash.mjs"),
        import("shiki/langs/typescript.mjs"),
        import("shiki/langs/markdown.mjs"),
        import("shiki/langs/nginx.mjs"),
      ],
      engine: createJavaScriptRegexEngine(),
    })
  )
  return highlighter
}

export async function highlight(code: string, lang: CodeLanguage) {
  const shiki = await loadHighlighter()
  return shiki.codeToHtml(code, {
    lang: lang === "text" ? "plaintext" : lang,
    themes: { light: "github-light", dark: "github-dark" },
    defaultColor: false,
  })
}

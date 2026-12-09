export const config = {
  appName: "Gloffer AI chatbot",
  githubUrl: "https://github.com/janprikryl1/gloffer-chatbot",
  mcpPath: "/mcp",
  maxMessageLength: 2000,
} as const

export const mcpEndpoint = () => `${window.location.origin}${config.mcpPath}`

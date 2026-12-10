export function appendTranscript(draft, transcript, limit = 2000) {
  const text = transcript.trim();
  if (!text) return draft;
  const separator = draft && !/\s$/.test(draft) ? " " : "";
  return `${draft}${separator}${text}`.slice(0, limit);
}

export function recognitionError(code) {
  if (code === "not-allowed" || code === "service-not-allowed") return "O acesso ao microfone foi negado. Confira as permissões do navegador.";
  if (code === "audio-capture") return "Não foi possível acessar o microfone. Verifique o dispositivo.";
  if (code === "no-speech") return "Nenhuma fala foi reconhecida. Tente novamente.";
  if (code === "network") return "O serviço de reconhecimento de voz está indisponível. Verifique a conexão.";
  return "Não foi possível reconhecer a fala. Tente novamente ou digite sua pergunta.";
}

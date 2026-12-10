import { useEffect, useRef, useState } from "react";
import { Link } from "react-router-dom";
import api from "../services/api";
import { appendTranscript, recognitionError } from "../services/voice";

const profiles = {
  admin: { title: "Assistente de gestão", description: "Para dúvidas sobre organização da clínica e processos administrativos.", example: "Como posso organizar as permissões da equipe?", path: "/admin" },
  medico: { title: "Assistente médico", description: "Para apoiar dúvidas gerais e a organização do trabalho médico.", example: "Como posso estruturar uma rotina de atendimento?", path: "/medico" },
  recepcao: { title: "Assistente de recepção", description: "Para apoiar a organização da agenda e a comunicação da equipe.", example: "Como organizar confirmações de consultas?", path: "/recepcao" },
  financeiro: { title: "Assistente financeiro", description: "Para dúvidas gerais sobre processos e organização financeira.", example: "Como organizar contas a receber?", path: "/financeiro" },
};

export default function Assistant({ user }) {
  const profile = profiles[user.role];
  const [messages, setMessages] = useState([]);
  const [draft, setDraft] = useState("");
  const [sending, setSending] = useState(false);
  const [error, setError] = useState("");
  const [voiceError, setVoiceError] = useState("");
  const [listening, setListening] = useState(false);
  const [speaking, setSpeaking] = useState(null);
  const [readAloud, setReadAloud] = useState(false);
  const recognition = useRef(null);
  const speech = useRef(null);
  const readAloudRef = useRef(false);
  const mounted = useRef(true);
  const Recognition = window.SpeechRecognition || window.webkitSpeechRecognition;
  const canSpeak = Boolean(window.speechSynthesis && window.SpeechSynthesisUtterance);

  useEffect(() => {
    mounted.current = true;
    return () => {
      mounted.current = false;
      if (recognition.current) {
        recognition.current.onend = null;
        recognition.current.onresult = null;
        recognition.current.onerror = null;
        recognition.current.abort();
        recognition.current = null;
      }
      if (speech.current) { window.speechSynthesis.cancel(); speech.current = null; }
    };
  }, []);

  function stopSpeaking() {
    if (speech.current) {
      speech.current = null;
      window.speechSynthesis.cancel();
      setSpeaking(null);
    }
  }

  function speak(text, index) {
    if (!canSpeak) return;
    if (speech.current) stopSpeaking();
    setVoiceError("");
    const utterance = new SpeechSynthesisUtterance(text);
    utterance.lang = "pt-BR";
    const voice = window.speechSynthesis.getVoices().find(item => item.lang.toLowerCase() === "pt-br");
    if (voice) utterance.voice = voice;
    speech.current = utterance;
    setSpeaking(index);
    utterance.onend = () => { if (mounted.current && speech.current === utterance) { speech.current = null; setSpeaking(null); } };
    utterance.onerror = () => { if (mounted.current && speech.current === utterance) { speech.current = null; setSpeaking(null); setVoiceError("Não foi possível reproduzir a resposta. Verifique o áudio do dispositivo."); } };
    try { window.speechSynthesis.speak(utterance); }
    catch { speech.current = null; setSpeaking(null); setVoiceError("Não foi possível reproduzir a resposta. Verifique o áudio do dispositivo."); }
  }

  function toggleListening() {
    if (recognition.current) { recognition.current.stop(); return; }
    if (!Recognition || sending) return;
    stopSpeaking(); setVoiceError("");
    const instance = new Recognition();
    instance.lang = "pt-BR";
    instance.continuous = false;
    instance.interimResults = false;
    instance.onresult = event => {
      let text = "";
      for (let i = event.resultIndex; i < event.results.length; i++) if (event.results[i].isFinal) text += ` ${event.results[i][0].transcript}`;
      if (mounted.current && text.trim()) setDraft(current => appendTranscript(current, text));
    };
    instance.onerror = event => { if (mounted.current && event.error !== "aborted") setVoiceError(recognitionError(event.error)); };
    instance.onend = () => { if (recognition.current === instance) recognition.current = null; if (mounted.current) setListening(false); };
    recognition.current = instance;
    setListening(true);
    try { instance.start(); }
    catch { recognition.current = null; setListening(false); setVoiceError("Não foi possível iniciar o microfone. Tente novamente."); }
  }

  async function send(event) {
    event.preventDefault();
    const message = draft.trim();
    if (!message || sending || listening) return;
    stopSpeaking();
    setError(""); setSending(true); setDraft("");
    const history = messages.slice(-12).map(item => ({ role: item.role, content: item.content.slice(0, 2000) }));
    setMessages(current => [...current, { role: "user", content: message }]);
    try {
      const { data } = await api.post("/assistant/messages", { message, history });
      setMessages(current => [...current, { role: "assistant", content: data.reply }]);
      if (mounted.current && readAloudRef.current) speak(data.reply, messages.length + 1);
    } catch (err) {
      setMessages(current => current.slice(0, -1));
      setDraft(message);
      setError(err.response?.status === 429 ? "Muitas solicitações. Aguarde um minuto e tente novamente." : err.response?.data?.message || "Não foi possível conectar ao assistente. Tente novamente.");
    } finally { setSending(false); }
  }

  return <div className="app-shell patient-shell"><header className="app-header"><Link className="brand" to={profile.path}><span className="brand-symbol">✚</span><span>MedCore<small>GESTÃO DE SAÚDE</small></span></Link><div className="header-actions"><span className="header-user">{user.name}</span><Link className="back-link" to={profile.path}>← <span>Voltar ao painel</span></Link></div></header>
    <main className="content assistant-content"><div className="breadcrumb"><Link to={profile.path}>Início</Link><span>/</span><strong>Assistente</strong></div>
      <div className="page-heading"><div><span className="eyebrow">ASSISTENTE DE IA</span><h1>{profile.title}<span className="heading-dot">.</span></h1><p>{profile.description}</p></div></div>
      <section className="assistant-panel"><div className="assistant-intro"><div className="assistant-icon">✦</div><div><h2>Como posso ajudar?</h2><p>Converse sobre dúvidas gerais do seu setor.</p></div>{messages.length > 0 && <button type="button" className="secondary" disabled={sending || listening} onClick={() => { stopSpeaking(); setMessages([]); setError(""); setVoiceError(""); }}>Nova conversa</button>}</div>
        <div className="assistant-privacy"><strong>Privacidade:</strong> suas perguntas são enviadas à OpenAI. Não inclua nomes, documentos, informações de saúde ou outros dados pessoais e confidenciais.</div>
        <div className="assistant-conversation" aria-live="polite" aria-label="Conversa com o assistente">{messages.length === 0 ? <div className="assistant-empty"><div className="assistant-empty-icon">✦</div><strong>Vamos começar?</strong><p>Faça uma pergunta sobre o seu trabalho.</p><button type="button" className="assistant-example" onClick={() => setDraft(profile.example)}>{profile.example} ↗</button></div> : messages.map((item, index) => <div className={`assistant-message message-${item.role}`} key={`${item.role}-${index}`}><span className="message-label">{item.role === "user" ? "Você" : "Assistente"}</span><div className="message-bubble">{item.content}</div>{item.role === "assistant" && canSpeak && <button type="button" className="voice-play" onClick={() => speaking === index ? stopSpeaking() : speak(item.content, index)}>{speaking === index ? "■ Parar leitura" : "▶ Ouvir resposta"}</button>}</div>)}{sending && <p className="assistant-thinking" role="status">Assistente preparando uma resposta...</p>}</div>
        {error && <p className="error notice" role="alert">{error}</p>}
        {voiceError && <p className="error notice" role="alert">{voiceError}</p>}
        <form className="assistant-compose" onSubmit={send}><label htmlFor="assistant-question" className="sr-only">Sua pergunta</label><textarea id="assistant-question" placeholder="Escreva ou dite sua pergunta..." rows={3} maxLength={2000} value={draft} onChange={e => setDraft(e.target.value)} disabled={sending} /><div className="voice-controls"><button type="button" className={`secondary voice-mic ${listening ? "is-listening" : ""}`} onClick={toggleListening} disabled={!Recognition || sending} aria-pressed={listening}>{listening ? "■ Parar ditado" : "🎙 Ditar pergunta"}</button>{canSpeak && <label className="voice-option"><input type="checkbox" checked={readAloud} onChange={e => { readAloudRef.current = e.target.checked; setReadAloud(e.target.checked); if (!e.target.checked) stopSpeaking(); }} /> Ler respostas automaticamente</label>}</div><p className="voice-hint" role="status">{listening ? "Ouvindo... fale e depois revise o texto antes de enviar." : !Recognition ? "Ditado não disponível neste navegador; você ainda pode digitar." : "O navegador pode enviar o áudio a um serviço de reconhecimento. Não dite dados pessoais ou de pacientes."}</p><div className="assistant-compose-footer"><span>Conversa disponível somente nesta página. As respostas podem conter erros.</span><button disabled={sending || listening || !draft.trim()}>{sending ? "Enviando..." : "Enviar pergunta →"}</button></div></form>
      </section>
    </main><footer className="app-footer">MedCore <span>·</span> Cuidado que conecta.</footer></div>;
}

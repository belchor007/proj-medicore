import { useEffect, useState } from "react";
import api from "../services/api";
import { useClinicName } from "../services/useClinicName";

export default function QueueDisplay() {
  const clinicName = useClinicName();
  const [tickets, setTickets] = useState(null);
  const [error, setError] = useState(false);
  useEffect(() => {
    let active = true, sequence = 0;
    const load = () => {
      const id = ++sequence;
      api.get("/queue/display").then(({ data }) => { if (active && id === sequence) { setTickets(data.tickets); setError(false); } })
        .catch(() => { if (active && id === sequence) { setTickets(null); setError(true); } });
    };
    load();
    const timer = setInterval(load, 5000);
    return () => { active = false; clearInterval(timer); };
  }, []);
  return <main className="queue-display"><header><span>✚ MedCore{clinicName && <small className="queue-clinic-name">{clinicName}</small>}</span><small>PAINEL DE SENHAS</small></header><section className="queue-display-main"><span>ÚLTIMA SENHA CHAMADA</span>{error ? <p role="alert">Painel desconectado. Tentando reconectar...</p> : tickets === null ? <p role="status">Carregando...</p> : tickets.length === 0 ? <p>Aguardando chamadas</p> : <strong aria-live="polite">{tickets[0].code}</strong>}</section>{tickets?.length > 1 && <section className="queue-display-recent"><span>CHAMADAS ANTERIORES</span><div>{tickets.slice(1).map((ticket, index) => <strong key={`${ticket.code}-${index}`}>{ticket.code}</strong>)}</div></section>}<footer>Ao ver sua senha, procure a recepção para orientação.</footer></main>;
}

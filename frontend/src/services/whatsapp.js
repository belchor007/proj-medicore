export function whatsappLink(appointment) {
  const raw = appointment.patient?.phone?.replace(/\D/g, "") || "";
  const phone = raw.length === 13 && raw.startsWith("55") ? raw.slice(2) : raw;
  const name = appointment.patient?.name?.trim();
  const procedure = appointment.procedure_name?.trim();
  if (!/^[1-9]{2}9\d{8}$/.test(phone) || !name || !procedure || !appointment.starts_at) return null;
  const date = appointment.starts_at.slice(0, 10).split("-").reverse().join("/");
  const time = appointment.starts_at.slice(11, 16);
  const message = `Olá, ${name}! Sua consulta ou exame (${procedure}) está agendado para ${date}, às ${time} (horário de Brasília). Você pode confirmar sua presença, por favor?`;
  return `https://wa.me/55${phone}?text=${encodeURIComponent(message)}`;
}

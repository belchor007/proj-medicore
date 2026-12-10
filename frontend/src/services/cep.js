export async function lookupCep(cep, { signal, fetcher = fetch } = {}) {
  if (!/^\d{8}$/.test(cep)) throw new Error("invalid");

  const response = await fetcher(`https://viacep.com.br/ws/${cep}/json/`, { signal });
  if (!response.ok) throw new Error("unavailable");
  const data = await response.json();
  if (data.erro) throw new Error("not_found");
  const locality = [data.localidade, data.uf].filter(Boolean).join(" - ");
  const address = [data.logradouro, data.bairro, locality].filter(Boolean).join(", ");
  if (!address) throw new Error("empty");
  return address;
}

export const paymentMethods = {
  pix: "Pix",
  credit_card: "Cartão de crédito",
  debit_card: "Cartão de débito",
  cash: "Dinheiro",
  bank_transfer: "Transferência bancária",
  bank_slip: "Boleto",
  other: "Outra forma",
};

export function paymentMethodLabel(method) {
  return paymentMethods[method] || "Não informada";
}

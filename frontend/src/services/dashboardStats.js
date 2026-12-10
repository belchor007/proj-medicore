export function dashboardStats(appointments) {
  return {
    total: appointments.filter(item => item.status !== "cancelled").length,
    confirmed: appointments.filter(item => item.status === "confirmed").length,
    arrived: appointments.filter(item => item.status === "arrived").length,
    completed: appointments.filter(item => item.status === "completed").length,
  };
}

export const ORDER_STATUS_LABELS: Record<string, string> = {
    perlu_diproses: 'Perlu Diproses',
    sedang_diproses: 'Sedang Diproses',
    sedang_dikirim: 'Sedang Dikirim',
    pesanan_selesai: 'Pesanan Selesai',
    retur: 'Retur',
    dibatalkan: 'Dibatalkan',
    menunggu_packing: 'Menunggu Packing',
    proses_packing: 'Proses Packing',
    diterima_kurir: 'Diterima Kurir',
    archived: 'Belum masuk antrean',
};

export function getOrderStatusLabel(status?: string | null): string {
    if (!status) {
        return '-';
    }

    return ORDER_STATUS_LABELS[status] ?? status;
}

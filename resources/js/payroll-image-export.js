import html2canvas from "html2canvas";

document.addEventListener("click", async (event) => {
    if (!(event.target instanceof Element)) {
        return;
    }

    const button = event.target.closest("[data-payroll-image-export]");
    if (!(button instanceof HTMLButtonElement)) {
        return;
    }

    const actionContainer = button.closest("[data-payroll-image-actions]");
    const status = actionContainer?.querySelector("[data-payroll-image-status]");
    const slip = document.getElementById(button.dataset.payrollImageTarget || "");
    const filename = button.dataset.payrollImageFilename;

    if (!slip || !filename) {
        console.error("Ekspor PNG payroll tidak dapat menemukan slip atau nama file.");
        if (status) {
            status.textContent = "Slip tidak dapat ditemukan untuk diekspor.";
        }
        return;
    }

    const originalLabel = button.textContent;
    button.disabled = true;
    button.textContent = "Membuat PNG...";
    if (status) {
        status.textContent = "";
    }

    try {
        const canvas = await html2canvas(slip, {
            backgroundColor: "#ffffff",
            scale: 2,
            ignoreElements: (element) => element.classList?.contains("no-print") || false,
        });
        const image = await new Promise((resolve, reject) => {
            canvas.toBlob((blob) => {
                if (blob) {
                    resolve(blob);
                } else {
                    reject(new Error("Browser gagal membuat file PNG."));
                }
            }, "image/png");
        });
        const imageUrl = URL.createObjectURL(image);
        const download = document.createElement("a");
        download.href = imageUrl;
        download.download = filename;
        download.click();
        window.setTimeout(() => URL.revokeObjectURL(imageUrl), 1000);
        if (status) {
            status.textContent = "Gambar slip berhasil diunduh.";
        }
    } catch (error) {
        console.error("Gagal mengekspor slip payroll sebagai PNG.", error);
        if (status) {
            status.textContent = "Gagal membuat gambar slip. Silakan coba lagi.";
        }
    } finally {
        button.disabled = false;
        button.textContent = originalLabel;
    }
});

(function ($, Drupal, once) {
  "use strict";

  function preloadHtml2Canvas() {
    return new Promise((resolve) => {
      const dummy = document.createElement('div');
      dummy.style.width = '1px';
      dummy.style.height = '1px';
      dummy.style.position = 'absolute';
      dummy.style.left = '-9999px';
      dummy.style.top = '0';
      document.body.appendChild(dummy);

      html2canvas(dummy, { scale: 1 }).then(() => {
        dummy.remove();
        resolve();
      }).catch(() => {
        dummy.remove();
        resolve(); // proceed anyway
      });
    });
  }

  async function downloadPDF() {
    const element = document.getElementById('booking-ticket-pdf');
    if (!element) {
      console.log('Ticket container missing: #booking-ticket-pdf');
      return;
    }

    // Expand element so all content is visible
    const oldHeight = element.style.height;
    const oldOverflow = element.style.overflow;
    element.style.height = 'auto';
    element.style.overflow = 'visible';

    // Hide buttons before capture
    const actions = document.querySelector('.confirmation-actions');
    if (actions) actions.style.display = 'none';

    // Wait for layout/fonts/images to settle
    await new Promise(r => setTimeout(r, 400));

    try {
      const canvas = await html2canvas(element, {
        scale: 2,
        useCORS: true,
        allowTaint: true,
        scrollY: 0,
        logging: true,
      });

      const imgData = canvas.toDataURL('image/jpeg', 0.98);

      const { jsPDF } = window.jspdf;
      const pdf = new jsPDF('p', 'mm', 'a4');

      const pageWidth = 210;
      const pageHeight = 297;

      const imgProps = pdf.getImageProperties(imgData);
      const pdfWidth = pageWidth;
      const pdfHeight = (imgProps.height * pdfWidth) / imgProps.width;

      // multi-page logic
      if (pdfHeight <= pageHeight) {
        pdf.addImage(imgData, 'JPEG', 0, 0, pdfWidth, pdfHeight);
      } else {
        let position = 0;
        const pageCanvas = document.createElement('canvas');
        const pageCtx = pageCanvas.getContext('2d');

        pageCanvas.width = canvas.width;
        pageCanvas.height = Math.floor((pageHeight / pdfHeight) * canvas.height);

        while (position < canvas.height) {
          pageCtx.clearRect(0, 0, pageCanvas.width, pageCanvas.height);
          pageCtx.drawImage(
            canvas,
            0, position, canvas.width, pageCanvas.height,
            0, 0, pageCanvas.width, pageCanvas.height
          );

          const pageImg = pageCanvas.toDataURL('image/jpeg', 0.98);
          pdf.addImage(pageImg, 'JPEG', 0, 0, pdfWidth, pageHeight);

          position += pageCanvas.height;
          if (position < canvas.height) {
            pdf.addPage();
          }
        }
      }

      // Filename using ref param
      const urlParams = new URLSearchParams(window.location.search);
      const ref = urlParams.get('ref') || 'booking';
      pdf.save(`booking-confirmation-${ref}.pdf`);

    } catch (e) {
      console.error("PDF generation failed:", e);
      alert('PDF generation failed. Check console logs.');
    } finally {
      // restore styles
      element.style.height = oldHeight;
      element.style.overflow = oldOverflow;
      if (actions) actions.style.display = '';
    }
  }

  Drupal.behaviors.bookingConfirmationPDF = {
    attach(context) {
      once('download-booking-pdf', '#download-booking-pdf', context).forEach((el) => {
        el.addEventListener('click', async function (e) {
          e.preventDefault();
          await preloadHtml2Canvas();
          await downloadPDF();
        });
      });
    }
  };

})(jQuery, Drupal, once);

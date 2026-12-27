document.addEventListener("DOMContentLoaded", () => {
const wrapper = document.getElementById("signature-pad");
const clearButton = wrapper.querySelector("[data-action=clear]");
const undoButton = wrapper.querySelector("[data-action=undo]");
const canvas = wrapper.querySelector("canvas");
const signaturePad = new SignaturePad(canvas, {
    // It's Necessary to use an opaque color when saving image as JPEG;
    // this option can be omitted if only saving as PNG or SVG
    backgroundColor: 'rgb(255, 255, 255)'
});


function resizeCanvas() {

    const ratio = Math.max(window.devicePixelRatio || 1, 1);

    canvas.width = canvas.offsetWidth * ratio;
    canvas.height = canvas.offsetHeight * ratio;
    canvas.getContext("2d").scale(ratio, ratio);

    signaturePad.fromData(signaturePad.toData());
}

window.onresize = resizeCanvas;
resizeCanvas();

clearButton.addEventListener("click", () => {
    signaturePad.clear();
});

undoButton.addEventListener("click", () => {
    const data = signaturePad.toData();

    if (data) {
        data.pop(); // remove the last dot or line
        signaturePad.fromData(data);
    }
});

// Az aláírás az űrlappal együtt, ugyanabban a kérésben megy el
document.querySelector("[data-action=save-png]").addEventListener("click", (event) => {
    if (signaturePad.isEmpty()) {
        alert("Kérlek írd alá mentés előtt!");
        event.preventDefault();
        return;
    }

    document.getElementById("alairas").value = signaturePad.toDataURL();
});
});

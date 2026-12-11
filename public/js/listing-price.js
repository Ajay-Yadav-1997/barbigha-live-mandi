const cropInput = document.getElementById("crop_name");
const priceInput = document.getElementById("expected_price");
const hint = document.getElementById("mandi-reference-hint");
const useReferenceButton = document.getElementById("use-mandi-reference");
const listingForm = document.querySelector("form[data-district]");

if (cropInput && priceInput && hint && useReferenceButton && listingForm) {
  let debounceTimer;
  let requestId = 0;

  const loadReference = async (id) => {
    const commodity = cropInput.value.trim();
    useReferenceButton.hidden = true;

    if (!commodity) {
      hint.textContent = "Enter a crop name to check its Bihar mandi reference. Your asking price stays editable.";
      return;
    }

    hint.textContent = "Checking the latest available Bihar mandi reference…";
    const query = new URLSearchParams({
      commodity,
      district: listingForm.dataset.district,
    });

    try {
      const response = await fetch(`/api/rates/bihar/reference?${query}`, {
        headers: { Accept: "application/json" },
      });
      if (!response.ok) throw new Error(`Reference request failed (${response.status})`);

      const result = await response.json();
      if (id !== requestId) return;

      if (!Number.isFinite(Number(result.reference_price)) || Number(result.reference_price) <= 0) {
        hint.textContent = "No mandi reference is available for this crop and district. You can enter your own price.";
        return;
      }

      useReferenceButton.dataset.price = String(result.reference_price);
      useReferenceButton.hidden = false;
      const market = result.mandi_market ? ` · ${result.mandi_market}` : "";
      hint.textContent = `Mandi modal reference: ₹${Number(result.reference_price).toLocaleString("en-IN")} per quintal${market}. This is a guide; your asking price remains editable.`;
    } catch (error) {
      if (id !== requestId) return;
      console.error("Unable to load the crop's Bihar mandi reference.", error);
      hint.textContent = "Mandi reference could not be loaded. You can still enter your own price.";
    }
  };

  cropInput.addEventListener("input", () => {
    requestId += 1;
    const id = requestId;
    window.clearTimeout(debounceTimer);
    debounceTimer = window.setTimeout(() => loadReference(id), 350);
  });

  useReferenceButton.addEventListener("click", () => {
    priceInput.value = useReferenceButton.dataset.price;
    priceInput.dispatchEvent(new Event("input", { bubbles: true }));
  });

  if (cropInput.value.trim()) {
    loadReference(++requestId);
  }
}

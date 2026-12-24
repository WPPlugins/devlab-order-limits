document.querySelectorAll( '.dlol-product-notice' ).forEach(
	function (notice) {
		const rows = notice.querySelectorAll( '[data-dlol-variation]' );
		if ( ! rows.length) {
			return;
		}

		const form  = notice.closest( 'form' ) ||
		document.querySelector( 'form.variations_form[data-product_id="' + notice.dataset.dlolProduct + '"]' );
		const input = form && form.querySelector( 'input[name="variation_id"]' );
		if ( ! input) {
			return;
		}

		const hasDefaultNotice = Boolean( notice.querySelector( 'p:not([data-dlol-variation])' ) );
		const quantity         = form.classList.contains( 'variations_form' ) ? form.querySelector( 'input.qty' ) : null;
		const originalLimits   = quantity && {
			min: quantity.getAttribute( 'min' ),
			max: quantity.getAttribute( 'max' ),
			step: quantity.getAttribute( 'step' ),
		};
		const originalQuantity = quantity && quantity.value;
		let hadVariation       = false;
		const update           = function () {
			let selected = null;
			rows.forEach(
				function (row) {
					row.hidden = row.dataset.dlolVariation !== input.value;
					if ( ! row.hidden) {
						selected = row;
					}
				}
			);
			notice.hidden = ! hasDefaultNotice && ! selected;
			if ( ! quantity) {
				return;
			}
			// WooCommerce updates quantity limits on selection. Restore the original field when that selection is cleared.
			if ( ! input.value || '0' === input.value ) {
				if ( hadVariation ) {
					for ( const [name, value] of Object.entries( originalLimits ) ) {
						if ( null === value ) {
							quantity.removeAttribute( name );
						} else {
							quantity.setAttribute( name, value );
						}
					}
					quantity.value = originalQuantity;
				}
				hadVariation = false;
				return;
			}
			hadVariation = true;

			const step = selected && selected.dataset.dlolStep;
			if ( step || originalLimits.step) {
				quantity.setAttribute( 'step', step || originalLimits.step );
			} else {
				quantity.removeAttribute( 'step' );
			}
			if ( step && ( ! quantity.checkValidity() || Number( quantity.value ) % Number( step ) !== 0 )) {
				quantity.value = quantity.min;
			}
		};

		// Both WooCommerce product forms expose the chosen variation in this hidden field.
		new MutationObserver( update ).observe( input, {attributes: true, attributeFilter: ['value']} );
		update();
	}
);

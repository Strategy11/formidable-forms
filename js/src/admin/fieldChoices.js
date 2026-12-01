module.exports = function createFieldChoices( { callBuilderFeature, ensureFieldSettings, frmAdminJs, isProductField, builderScreen, renderDropdownPreview } ) {
	const { div, img, tag } = frmDom;

	function adjustConditionalLogicOptionOrders( fieldId, type ) {
		const update = () => callBuilderFeature( 'logic_option_sync', 'adjustConditionalLogicOptionOrders', fieldId, type );
		if ( builderScreen ) {
			builderScreen.whenLogicSettingsLoaded( fieldId, update );
		} else {
			update();
		}
	}

	function fillDropdownOpts( field, atts ) {
		if ( ! field ) {
			return;
		}
		const { sourceID } = atts;
		ensureFieldSettings( sourceID );
		if ( ! atts.settingsLoaded ) {
			builderScreen?.refreshWhenFieldSettingsLoad( [ sourceID ], () => refillDropdownOpts( field, atts ) );
		}
		const { placeholder } = atts;
		const isProduct = isProductField( sourceID );
		const showOther = atts.other;

		const opts = getMultipleOpts( sourceID, field.id.includes( 'frm_field_logic_opt' ) );
		if ( field.closest( '#frm-show-fields .frm_form_fields' ) && ! field.closest( '.frm-single-settings' ) ) {
			renderDropdownPreview( field, opts, placeholder );
			return;
		}
		removeDropdownOpts( field );
		let hasPlaceholder = placeholder !== undefined;

		for ( let i = 0; i < opts.length; i++ ) {
			let { label } = opts[ i ];
			const isOther = opts[ i ].key.includes( 'other' );

			if ( hasPlaceholder && label !== '' ) {
				addBlankSelectOption( field, placeholder );
			} else if ( hasPlaceholder ) {
				label = placeholder;
			}
			hasPlaceholder = false;

			if ( ! isOther || showOther ) {
				const opt = document.createElement( 'option' );
				opt.value = opts[ i ].saved;
				opt.innerHTML = purifyHtml( label );

				if ( isProduct ) {
					opt.setAttribute( 'data-price', opts[ i ].price );
				}

				field.append( opt );
			}
		}
	}

	function refillDropdownOpts( field, atts ) {
		if ( ! field.isConnected ) {
			return;
		}

		const { value } = field;
		fillDropdownOpts( field, { ...atts, settingsLoaded: true } );

		if ( value && field.options && Array.from( field.options ).some( option => option.value === value ) ) {
			field.value = value;
		}
	}

	function addBlankSelectOption( field, placeholder ) {
		const opt = document.createElement( 'option' );
		const { firstChild } = field;

		opt.value = '';
		opt.innerHTML = placeholder;
		if ( firstChild !== null ) {
			firstChild.before( opt );
			field.selectedIndex = 0;
		} else {
			field.append( opt );
		}
	}

	/**
	 * Get multiple options for a field.
	 *
	 * @param {string}  fieldId          The field id.
	 * @param {boolean} showValueAsLabel Whether to show the value as label for empty labels.
	 */
	function getMultipleOpts( fieldId, showValueAsLabel = false ) {
		ensureFieldSettings( fieldId );
		let i;
		let saved;
		let labelName;
		let label;
		let key;
		let optObj;
		let checked = false;
		const opts = [];
		let imageUrl = '';

		const optsContainer = document.getElementById( `frm_field_${ fieldId }_opts` );
		if ( ! optsContainer ) {
			return opts;
		}

		const optVals = jQuery( optsContainer ).find( `input[name^="field_options[options_${ fieldId }]"]` ).filter( '[name$="[label]"], [name*="[other_"]' );
		const isProduct = isProductField( fieldId );
		const showLabelWithImage = showingLabelWithImage( fieldId );
		const hasImageOptions = imagesAsOptions( fieldId );
		const separateValues = usingSeparateValues( fieldId );

		for ( i = 0; i < optVals.length; i++ ) {
			if ( optVals[ i ].name.indexOf( '[000]' ) > 0 ) {
				continue;
			}

			// Read the sibling inputs from the option's own row.
			const optionRow = optVals[ i ].closest( '.frm_single_option' ) || optsContainer;
			saved = optVals[ i ].value;
			label = saved;
			key = optVals[ i ].name.replace( `field_options[options_${ fieldId }][`, '' ).replace( '[label]', '' ).replace( ']', '' );

			if ( separateValues ) {
				labelName = optVals[ i ].name.replace( '[label]', '[value]' );
				saved = optionRow.querySelector( `input[name="${ labelName }"]` )?.value;

				if ( showValueAsLabel && '' === label ) {
					label = '' !== saved ? saved : frm_admin_js.no_label;
				}
			}

			if ( hasImageOptions ) {
				imageUrl = getImageUrlFromInput( optVals[ i ] );
				label = getImageLabel( label, showLabelWithImage, imageUrl );
			}

			/**
			 * @since 5.0.04
			 */
			label = frmAdminBuild.hooks.applyFilters( 'frm_choice_field_label', label, fieldId, optVals[ i ], hasImageOptions );

			const defaultInput = jQuery( optVals[ i ] ).siblings( 'input[type=checkbox]' );
			checked = defaultInput.length && defaultInput.prop( 'checked' );

			optObj = {
				saved,
				label,
				checked,
				key
			};

			if ( isProduct ) {
				labelName = optVals[ i ].name.replace( '[label]', '[price]' );
				optObj.price = optionRow.querySelector( `input[name="${ labelName }"]` )?.value;
			}

			opts.push( optObj );
		}

		return opts;
	}

	function getImageUrlFromInput( optVal ) {
		const wrapper = jQuery( optVal ).siblings( '.frm_image_preview_wrapper' );

		if ( ! wrapper.length ) {
			return '';
		}

		const img = wrapper.find( 'img' );
		if ( ! img.length ) {
			return '';
		}

		return img.attr( 'src' );
	}

	function purifyHtml( html ) {
		if ( html instanceof Element || html instanceof Document ) {
			html = html.outerHTML;
		}

		const clean = jQuery.parseHTML( html ).reduce(
			( total, currentNode ) => {
				const cleanNode = frmDom.cleanNode( currentNode );

				if ( '#text' === cleanNode.nodeName ) {
					return total + cleanNode.textContent;
				}

				return total + cleanNode.outerHTML;
			},
			''
		);

		if ( clean !== html ) {
			// Clean it until nothing changes, in case the stripped result is now unsafe.
			return purifyHtml( clean );
		}

		return clean;
	}

	function getImageLabel( label, showLabelWithImage, imageUrl ) {
		let originalLabel = label;

		originalLabel = purifyHtml( originalLabel );

		let labelImage;
		if ( imageUrl ) {
			labelImage = img( { src: imageUrl, alt: originalLabel } );
		} else {
			labelImage = div( { className: 'frm_empty_url' } );
			labelImage.innerHTML = frmAdminJs.image_placeholder_icon;
		}

		const imageLabelClass = showLabelWithImage ? ' frm_label_with_image' : '';

		const children = [ labelImage ];

		if ( showLabelWithImage ) {
			const imageLabel = tag( 'span', { className: 'frm_text_label_for_image_inner' } );
			imageLabel.innerHTML = originalLabel;
			children.push( tag( 'span', { className: 'frm_text_label_for_image', child: imageLabel } ) );
		}

		const labelNode = tag(
			'span',
			{
				className: `frm_image_option_container${ imageLabelClass }`,
				children
			}
		);

		return labelNode;
	}

	function removeDropdownOpts( field ) {
		let i;
		if ( field.options === undefined ) {
			return;
		}

		for ( i = field.options.length - 1; i >= 0; i-- ) {
			field.remove( i );
		}
	}

	/**
	 * Is the box checked to use separate values?
	 * @param {number} fieldId The field ID.
	 */
	function usingSeparateValues( fieldId ) {
		return isChecked( `separate_value_${ fieldId }` );
	}

	/**
	 * Is the box checked to use images as options?
	 * @param {number} fieldId The field ID.
	 */
	function imagesAsOptions( fieldId ) {
		let checked = false;
		const field = document.getElementsByName( `field_options[image_options_${ fieldId }]` );

		for ( let i = 0; i < field.length; i++ ) {
			if ( field[ i ].checked ) {
				checked = '0' !== field[ i ].value;
			}
		}

		/**
		 * @since 5.0.04
		 */
		return frmAdminBuild.hooks.applyFilters( 'frm_choice_field_images_as_options', checked, fieldId );
	}

	function showingLabelWithImage( fieldId ) {
		const isShowing = ! isChecked( `hide_image_text_${ fieldId }` );

		/**
		 * @since 5.0.04
		 */
		return frmAdminBuild.hooks.applyFilters( 'frm_choice_field_showing_label_with_image', isShowing, fieldId );
	}

	function isChecked( id ) {
		const field = document.getElementById( id );
		if ( ! field ) {
			return false;
		}
		return field.checked;
	}

	return {
		adjustConditionalLogicOptionOrders,
		fillDropdownOpts,
		getImageLabel,
		getMultipleOpts,
		imagesAsOptions,
		purifyHtml,
		showingLabelWithImage,
		usingSeparateValues,
	};
};

/* Front end: dietary filters with the WordPress Interactivity API (no page reload, no framework). */
import { store, getContext } from '@wordpress/interactivity';

const { state } = store( 'restaurant-menu', {
	state: {
		get isHidden() {
			const ctx = getContext();
			return state.diet !== '' && ! ctx.diets.includes( state.diet );
		},
		get isActive() {
			return state.diet === getContext().slug;
		},
	},
	actions: {
		toggle() {
			const { slug } = getContext();
			state.diet = state.diet === slug ? '' : slug;
		},
	},
} );

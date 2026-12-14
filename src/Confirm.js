/** A confirmation in a modal, as Concierge's "Undo anyway" and Agenda's deletions. */
import { Button } from '@wordpress/components';
import { __ } from '@wordpress/i18n';
import { Modal } from '@frascella-dev/banco-wp-ui-kit';

export default function Confirm( {
	title,
	children,
	confirmLabel,
	onConfirm,
	onCancel,
	busy = false,
	destructive = true,
} ) {
	return (
		<Modal title={ title } onRequestClose={ onCancel } size="small">
			<div className="banco-modal-lead">{ children }</div>
			<div className="banco-modal-actions">
				<Button variant="tertiary" onClick={ onCancel }>
					{ __( 'Cancel', 'qr-redirect' ) }
				</Button>
				<Button
					variant="primary"
					isDestructive={ destructive }
					onClick={ onConfirm }
					isBusy={ busy }
					disabled={ busy }
				>
					{ confirmLabel }
				</Button>
			</div>
		</Modal>
	);
}

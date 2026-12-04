/** A confirmation in a modal, as Concierge's "Undo anyway" and Agenda's deletions. */
import { Button, Modal } from '@wordpress/components';
import { __ } from '@wordpress/i18n';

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
			<div className="qr-redirect-modal-lead">{ children }</div>
			<div className="qr-redirect-modal-actions">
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

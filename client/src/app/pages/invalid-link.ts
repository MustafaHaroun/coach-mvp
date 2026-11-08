import { Component } from '@angular/core';

@Component({
  selector: 'app-invalid-link',
  template: `
    <section class="card">
      <h1>This link isn't valid</h1>
      <p>
        It may have expired or been replaced by a newer one. Please ask your coach to send you a
        fresh link.
      </p>
    </section>
  `,
})
export class InvalidLink {}
